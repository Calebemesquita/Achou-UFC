<?php

namespace Controllers;

use Exception;
use Core\RateLimiter;
use Core\Request;
use Core\Recaptcha;
use Services\AuthService;
use Validators\AuthValidator;

class AuthController extends BaseController
{
    public function register(Request $request): void
    {
        $dados = $request->getBody();
        $typeError = AuthValidator::registrationTypesError($dados);
        if ($typeError !== null) {
            $this->error($typeError, 400);
            return;
        }

        $recaptchaToken = $dados['recaptcha_token'] ?? '';
        if (empty($recaptchaToken)) {
            $this->respond(['error' => 'Verificação de segurança (reCAPTCHA) não realizada.'], 400);
            return;
        }


        try {
            $recaptchaValido = Recaptcha::verify($recaptchaToken, 'register');
        } catch (\RuntimeException $e) {
            $this->respond(['error' => 'Erro interno de configuração de segurança.'], 500);
            error_log('AuthController::register — ' . $e->getMessage());
            return;
        }

        if (!$recaptchaValido) {
            $this->error('Falha na verificação de segurança. Por favor, tente novamente.', 403);
            return;
        }

        $registration = AuthValidator::registrationData($dados);
        if (isset($registration['error'])) {
            $this->error($registration['error'], 400);
            return;
        }

        $account = $registration['data'];
        RateLimiter::check($this->rateLimitKey($account['email']), 'register', 5, 300);
        $registration = AuthValidator::completeRegistrationData($account);
        if (isset($registration['error'])) {
            $this->error($registration['error'], 400);
            return;
        }
        $account = $registration['data'];

        try {
            $userId = (new AuthService())->registerPendingAccount(
                $account['nome'],
                $account['email'],
                $account['senha'],
                $account['role'],
                $account['matricula']
            );

            $this->respond([
                'sucesso'    => true,
                'mensagem'   => 'Cadastro criado. Enviamos um código para seu email institucional para ativar a conta.',
                'usuario_id' => $userId,
                'requires_verification' => true,
                'email' => $account['email'],
            ], 201);

        } catch (\DomainException $e) {
            $this->respond(['error' => $e->getMessage()], 409);
        } catch (\PDOException $e) {
            if ($e->getCode() == 23505 || strpos($e->getMessage(), 'uq_') !== false) {
                $this->respond(['error' => 'Os dados informados (e-mail ou matrícula) já estão em uso no sistema.'], 409);
            } else {
                $this->respond(['error' => 'Erro interno ao registrar usuário.'], 500);
            }
            error_log('Erro de BD no registro: ' . $e->getMessage());
        } catch (\Exception $e) {
            error_log('Erro no registro de usuário: ' . $e->getMessage());
            $this->respond(['error' => $e->getMessage()], str_contains($e->getMessage(), 'já estão em uso') ? 409 : 400);
        }
    }

    public function login(Request $request): void
    {

        $dados = $request->getBody();

        if (!is_string($dados['email'] ?? null)
            || !is_string($dados['senha'] ?? null)
            || (isset($dados['recaptcha_token']) && !is_string($dados['recaptcha_token']))) {
            $this->respond(['error' => 'Tipos de dados inválidos no payload.'], 400);
            return;
        }

        $recaptchaToken = $dados['recaptcha_token'] ?? '';
        if (empty($recaptchaToken)) {
            $this->respond(['error' => 'Verificação de segurança (reCAPTCHA) não realizada.'], 400);
            return;
        }

        try {
            $recaptchaValido = Recaptcha::verify($recaptchaToken, 'login');
        } catch (\RuntimeException $e) {
            $this->respond(['error' => 'Erro interno de configuração de segurança.'], 500);
            error_log('AuthController::login — ' . $e->getMessage());
            return;
        }

        if (!$recaptchaValido) {
            $this->respond(['error' => 'Falha na verificação de segurança. Por favor, tente novamente.'], 403);
            return;
        }
        // ── fim reCAPTCHA ──────────────────────────────────────────────────────

        if (empty($dados['email']) || empty($dados['senha'])) {
            $this->respond(['error' => 'Email e senha são obrigatórios.'], 400);
            return;
        }

        $email = filter_var($dados['email'], FILTER_VALIDATE_EMAIL);
        $senha = $dados['senha'];
        $rateLimitEmail = $email ? strtolower($email) : strtolower(trim((string) $dados['email']));
        RateLimiter::check($this->rateLimitKey($rateLimitEmail), 'login', 5, 300);

        if (!$email) {
            $this->respond(['error' => 'Credenciais inválidas.'], 401);
            return;
        }

        $authService = new AuthService();
        try {
            $result = $authService->login($email, $senha);
        } catch (\RuntimeException $e) {
            error_log('AuthController::login — configuração JWT inválida: ' . $e->getMessage());
            $this->error('Configuração de autenticação inválida no servidor.', 500);
            return;
        } catch (\Throwable $e) {
            error_log('AuthController::login — erro ao iniciar sessão: ' . $e->getMessage());
            $this->error('Erro interno ao iniciar sessão.', 500);
            return;
        }

        if ($result['type'] === 'invalid_credentials') {
            $this->respond(['error' => 'Credenciais inválidas.'], 401);
            return;
        }

        if ($result['type'] === 'activation_email_failed') {
            $this->error(
                'Sua conta precisa ser ativada, mas não foi possível enviar o código agora. Tente novamente em instantes.',
                500
            );
            return;
        }

        if ($result['type'] === 'verification_required') {
            $this->respond([
                'error' => $result['sent']
                    ? 'Sua conta ainda não está ativa. Enviamos um código para seu email institucional; informe o código para ativar a conta.'
                    : 'Sua conta ainda não está ativa. Use o código de ativação já enviado para seu email institucional ou solicite reenvio.',
                'requires_verification' => true,
                'email' => $result['email'],
            ], 403);
            return;
        }

        RateLimiter::reset($this->rateLimitKey($email), 'login');
        $user = $result['user'];

        $this->respond([
            'sucesso' => true,
            'token'   => $result['token'],
            'usuario' => [
                'id'        => $user['id'],
                'nome'      => $user['nome'],
                'email'     => $user['email'],
                'role'      => $user['role'],
                'matricula' => $user['matricula'] ?? null,
                'siap'      => $user['siap'] ?? null,
            ],
        ], 200);
    }

    public function verifyEmail(Request $request): void
    {
        $dados = $request->getBody();

        $codigo = $dados['codigo'] ?? null;
        if (!is_string($dados['email'] ?? null)
            || !is_string($codigo)
            || !preg_match('/^\d{6}$/', $codigo)) {
            $this->respond(['error' => 'Informe um email válido e um código de 6 dígitos.'], 400);
            return;
        }

        $email = filter_var($dados['email'], FILTER_VALIDATE_EMAIL);
        if (!$email) {
            $this->respond(['error' => 'Formato de email inválido.'], 400);
            return;
        }

        RateLimiter::check($this->rateLimitKey($email), 'verify-email', 8, 300);

        $resultado = (new AuthService())->verifyEmail($email, $codigo);

        if (!$resultado['ok']) {
            $this->respond(['error' => $resultado['error'] ?? 'Código inválido ou expirado.'], 400);
            return;
        }

        $this->respond([
            'sucesso' => true,
            'mensagem' => 'Conta ativada com sucesso. Agora você já pode fazer login.',
        ], 200);
    }

    public function resendVerification(Request $request): void
    {
        $dados = $request->getBody();
        if (!is_string($dados['email'] ?? null)) {
            $this->respond(['error' => 'Tipos de dados inválidos no payload.'], 400);
            return;
        }

        $email = filter_var($dados['email'] ?? '', FILTER_VALIDATE_EMAIL);
        if (!$email) {
            $this->respond(['error' => 'Informe um email válido.'], 400);
            return;
        }

        RateLimiter::check($this->rateLimitKey($email), 'resend-verification', 3, 300);

        $result = (new AuthService())->resendVerification($email);
        if ($result === 'ignored') {
            $this->respond(['sucesso' => true, 'mensagem' => 'Se a conta precisar de ativação, um novo código será enviado.'], 200);
            return;
        }
        if ($result === 'failed') {
            $this->respond(['error' => 'Não foi possível enviar o código agora. Tente novamente em instantes.'], 500);
            return;
        }

        $this->respond(['sucesso' => true, 'mensagem' => 'Novo código enviado para seu email institucional.'], 200);
    }

    private function rateLimitKey(string $email): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        return $ip . '|' . strtolower($email);
    }

    public function logout(Request $request): void
    {
        $payload = $this->currentUser();
        if (!(new AuthService())->logout((int) $payload->sub)) {
            $this->respond(['error' => 'Usuário não encontrado.'], 404);
            return;
        }

        $this->respond([
            'sucesso'  => true,
            'mensagem' => 'Logout efetuado com sucesso. Remova o token do armazenamento do cliente.',
        ], 200);
    }
}
