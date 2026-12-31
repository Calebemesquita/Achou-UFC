<?php

declare(strict_types=1);

namespace Validators;

use Core\Texto;

final class AuthValidator
{
    public static function registrationTypesError(array $data): ?string
    {
        foreach (['nome', 'email', 'senha', 'role', 'matricula', 'recaptcha_token'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                return 'Tipos de dados inválidos no payload.';
            }
        }

        if (!is_string($data['email'] ?? null)) {
            return 'Tipos de dados inválidos no payload.';
        }

        return null;
    }

    /** @return array{data?: array, error?: string} */
    public static function registrationData(array $data): array
    {
        if (empty($data['nome']) || empty($data['email']) || empty($data['senha']) || empty($data['role'])) {
            return ['error' => 'Nome, email, senha e role são obrigatórios.'];
        }

        $role = strtolower(trim($data['role']));
        if (!in_array($role, ['admin', 'aluno'], true)) {
            return ['error' => 'Role inválida. Utilize apenas admin ou aluno.'];
        }

        if ($role === 'admin') {
            return ['error' => 'Cadastro público de administradores não é permitido.'];
        }

        $studentNumber = null;
        if ($role === 'aluno') {
            if (empty($data['matricula'])) {
                return ['error' => 'A matrícula é obrigatória para alunos.'];
            }

            $studentNumber = trim(preg_replace('/\s+/', '', $data['matricula']));
            if (!preg_match('/^\d{6,12}$/', $studentNumber)) {
                return ['error' => 'Formato de matrícula inválido. Use apenas números (6 a 12 dígitos).'];
            }
        }

        if (strlen($data['senha']) < 8 || strlen($data['senha']) > 72) {
            return ['error' => 'A senha deve ter entre 8 e 72 caracteres.'];
        }

        $email = filter_var($data['email'], FILTER_VALIDATE_EMAIL);
        if (!$email) {
            return ['error' => 'Formato de email inválido.'];
        }
        $email = strtolower($email);

        return [
            'data' => [
                'nome' => $data['nome'],
                'email' => $email,
                'senha' => $data['senha'],
                'role' => $role,
                'matricula' => $studentNumber,
            ],
        ];
    }

    /** @return array{data?: array, error?: string} */
    public static function completeRegistrationData(array $data): array
    {
        $name = Texto::limpar($data['nome']);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
            return ['error' => 'O nome deve ter entre 3 e 150 caracteres.'];
        }

        if (!preg_match('/^[a-zA-Z0-9._%+-]+@(alu\.)?ufc\.br$/', $data['email'])) {
            return ['error' => 'Apenas e-mails institucionais (@ufc.br ou @alu.ufc.br) são permitidos.'];
        }

        $data['nome'] = $name;
        return ['data' => $data];
    }
}
