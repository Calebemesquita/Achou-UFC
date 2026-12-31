<?php

declare(strict_types=1);

namespace Services;

use Core\Database;
use Core\Mailer;
use Firebase\JWT\JWT;
use Models\Usuario;
use RuntimeException;
use Throwable;

final class AuthService
{
    public function authenticate(string $email, string $password): ?array
    {
        return (new Usuario())->verificarCredenciais($email, $password);
    }

    /** @return array{type: string, user?: array, token?: string, sent?: bool, email?: string} */
    public function login(string $email, string $password): array
    {
        $user = $this->authenticate($email, $password);
        if ($user === null) {
            return ['type' => 'invalid_credentials'];
        }

        if ($user['role'] === 'aluno' && empty($user['email_verificado_em'])) {
            $sent = false;
            $users = new Usuario();
            if (!$users->possuiCodigoAtivacaoValido((int) $user['id'])) {
                $code = $users->gerarCodigoVerificacao((int) $user['id']);
                if (!$this->sendActivationCode($user['email'], $user['nome'], $code)) {
                    return ['type' => 'activation_email_failed'];
                }
                $sent = true;
            }

            return [
                'type' => 'verification_required',
                'sent' => $sent,
                'email' => $user['email'],
            ];
        }

        return [
            'type' => 'authenticated',
            'user' => $user,
            'token' => $this->issueAccessToken($user),
        ];
    }

    public function registerPendingAccount(
        string $name,
        string $email,
        string $password,
        string $role,
        ?string $studentNumber
    ): int {
        $database = Database::getConnection();
        $users = new Usuario();

        $database->beginTransaction();
        try {
            $existingUser = $users->findByEmail($email);
            if ($existingUser && !empty($existingUser['email_verificado_em'])) {
                throw new \DomainException('Este e-mail já está em uso por uma conta ativa.');
            }

            if ($studentNumber !== null && $users->matriculaEmUsoPorContaVerificada($studentNumber)) {
                throw new \DomainException('Esta matrícula já está em uso por uma conta ativa.');
            }

            $userId = $existingUser ? (int) $existingUser['id'] : null;
            if ($studentNumber !== null) {
                $users->removerContasNaoVerificadasPorMatricula($studentNumber, $userId);
            }

            if ($userId !== null) {
                $users->updatePendingRegistration($userId, $name, $email, $password);
            } else {
                $userId = $users->create($name, $email, $password, $role);
            }

            if ($role === 'aluno' && $studentNumber !== null) {
                $users->upsertAlunoMatricula($userId, $studentNumber);
            }

            $activationCode = $users->gerarCodigoVerificacao($userId);
            if (!$this->sendActivationCode($email, $name, $activationCode)) {
                throw new RuntimeException(
                    'Não foi possível enviar o código de ativação. Verifique o email informado e tente novamente.'
                );
            }

            $database->commit();
            return $userId;
        } catch (Throwable $exception) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $exception;
        }
    }

    public function sendActivationCode(string $email, string $name, string $code): bool
    {
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $html = "
            <p>Olá, {$safeName}.</p>
            <p>Use o código abaixo para ativar sua conta no Achou UFC:</p>
            <p style=\"font-size:24px;font-weight:bold;letter-spacing:4px;\">{$safeCode}</p>
            <p>O código expira em 15 minutos. Se você não solicitou este cadastro, ignore este email.</p>
        ";

        return Mailer::enviar($email, $name, 'Código de ativação - Achou UFC', $html);
    }

    public function verifyEmail(string $email, string $code): array
    {
        return (new Usuario())->verificarCodigoEmail($email, $code);
    }

    public function resendVerification(string $email): string
    {
        $users = new Usuario();
        $user = $users->findByEmail($email);
        if (!$user || !empty($user['email_verificado_em'])) {
            return 'ignored';
        }

        $code = $users->gerarCodigoVerificacao((int) $user['id']);
        return $this->sendActivationCode($user['email'], $user['nome'], $code) ? 'sent' : 'failed';
    }

    public function logout(int $userId): bool
    {
        return (new Usuario())->invalidateSessions($userId);
    }

    public function issueAccessToken(array $user): string
    {
        $secret = $_ENV['JWT_SECRET'] ?? '';
        if (!is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException('JWT_SECRET must contain at least 32 characters.');
        }

        $configuredExpiration = $_ENV['JWT_EXPIRATION'] ?? '1200';
        $expiration = filter_var($configuredExpiration, FILTER_VALIDATE_INT);
        if ($expiration === false || $expiration < 60) {
            throw new RuntimeException('JWT_EXPIRATION must be an integer of at least 60 seconds.');
        }

        $issuedAt = time();
        $payload = [
            'iss' => 'achados_e_perdidos_ufc',
            'jti' => bin2hex(random_bytes(16)),
            'iat' => $issuedAt,
            'exp' => $issuedAt + $expiration,
            'sub' => (int) $user['id'],
            'role' => $user['role'],
            'token_version' => (int) $user['token_version'],
        ];

        return JWT::encode($payload, $secret, 'HS256');
    }
}
