<?php

declare(strict_types=1);

namespace Services;

use Core\Texto;
use DomainException;
use InvalidArgumentException;
use Models\Usuario;
use OutOfBoundsException;

final class UsuarioService
{
    public function listUsers(int $limit, int $offset, array $filters): array
    {
        $users = new Usuario();

        return [
            'total' => $users->countFiltered($filters),
            'data' => $users->findAll($limit, $offset, $filters),
        ];
    }

    /** @return array{changed: bool, user: array{id: int, nome: string, email: string, role: string}} */
    public function updateProfile(int $targetId, int $actorId, string $actorRole, array $data): array
    {
        $isSelf = $actorId === $targetId;
        if ($actorRole !== 'admin' && !$isSelf) {
            throw new DomainException('Acesso negado. Você só pode alterar os seus próprios dados.', 403);
        }

        if (!is_string($data['nome'] ?? null) || !is_string($data['email'] ?? null)) {
            throw new InvalidArgumentException('Nome e email devem ser strings.');
        }
        $users = new Usuario();
        $existingUser = $users->findById($targetId);
        if (!$existingUser) {
            throw new OutOfBoundsException('Usuário não encontrado.');
        }

        $name = Texto::limpar($data['nome']);
        $email = filter_var($data['email'], FILTER_VALIDATE_EMAIL);
        if (isset($data['role']) && !is_string($data['role'])) {
            throw new InvalidArgumentException('Role deve ser uma string.');
        }
        $role = !empty($data['role'])
            ? strtolower(htmlspecialchars(strip_tags($data['role']), ENT_QUOTES, 'UTF-8'))
            : $existingUser['role'];

        if (!$email) {
            throw new InvalidArgumentException('Formato de email inválido.');
        }
        $email = strtolower($email);

        if ($email !== strtolower($existingUser['email'])) {
            throw new InvalidArgumentException(
                'A troca de email exige uma nova verificação e não está disponível nesta rota.'
            );
        }
        if (!in_array($role, ['admin', 'aluno'], true)) {
            throw new InvalidArgumentException('Role inválida. Use "admin" ou "aluno".');
        }
        if ($isSelf && $role !== $existingUser['role']) {
            throw new DomainException('Você não tem permissão para alterar o seu próprio nível de acesso.', 403);
        }

        if (!$isSelf && $role === 'admin' && $existingUser['role'] !== 'admin') {
            if (empty($data['senha_admin'])) {
                throw new InvalidArgumentException(
                    'Confirme sua senha de administrador para promover este usuário a admin.'
                );
            }
            if (!is_string($data['senha_admin'])) {
                throw new InvalidArgumentException('Senha de administrador deve ser uma string.');
            }

            $admin = $users->findByIdComSenha($actorId);
            if (!$admin || !password_verify($data['senha_admin'], $admin['senha'])) {
                throw new DomainException('Senha de administrador incorreta. Acesso negado.', 403);
            }
        }

        if (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
            throw new InvalidArgumentException('O nome deve ter entre 3 e 150 caracteres.');
        }
        if (!preg_match('/^[a-zA-Z0-9._%+-]+@(alu\.)?ufc\.br$/', $email)) {
            throw new InvalidArgumentException(
                'Apenas e-mails institucionais (@ufc.br ou @alu.ufc.br) são permitidos.'
            );
        }

        $changed = $users->update($targetId, $name, $email, $role);

        return [
            'changed' => $changed,
            'user' => ['id' => $targetId, 'nome' => $name, 'email' => $email, 'role' => $role],
        ];
    }

    public function updatePassword(int $targetId, int $actorId, string $actorRole, array $data): void
    {
        if (!is_string($data['nova_senha'] ?? null) || $data['nova_senha'] === '') {
            throw new InvalidArgumentException('O campo nova_senha deve conter uma string.');
        }
        foreach (['senha_atual', 'senha_admin'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                throw new InvalidArgumentException("O campo {$field} deve ser uma string.");
            }
        }
        if (strlen($data['nova_senha']) < 8 || strlen($data['nova_senha']) > 72) {
            throw new InvalidArgumentException('A nova senha deve ter entre 8 e 72 caracteres.');
        }

        $users = new Usuario();
        $targetUser = $users->findByIdComSenha($targetId);
        if (!$targetUser) {
            throw new OutOfBoundsException('Usuário não encontrado.');
        }

        if ($actorId === $targetId) {
            if (empty($data['senha_atual'])) {
                throw new InvalidArgumentException('A senha atual é obrigatória para alterar sua própria senha.');
            }
            if (!password_verify($data['senha_atual'], $targetUser['senha'])) {
                throw new DomainException('A senha atual está incorreta.', 401);
            }
        } else {
            if ($actorRole !== 'admin') {
                throw new DomainException('Você não tem permissão para alterar a senha de outro usuário.', 403);
            }
            if ($targetUser['role'] === 'admin') {
                throw new DomainException('Um administrador não pode resetar a senha de outro administrador.', 403);
            }
            if (empty($data['senha_admin'])) {
                throw new InvalidArgumentException(
                    'Confirme sua senha de administrador para resetar a senha de outro usuário.'
                );
            }

            $admin = $users->findByIdComSenha($actorId);
            if (!$admin || !password_verify($data['senha_admin'], $admin['senha'])) {
                throw new DomainException('Senha do administrador incorreta. Acesso negado.', 403);
            }
        }

        if (!$users->updatePassword($targetId, $data['nova_senha'])) {
            throw new \RuntimeException('Falha ao atualizar a senha no banco.');
        }
    }
}
