<?php

declare(strict_types=1);

namespace Services;

use Firebase\JWT\JWT;
use Models\Usuario;
use RuntimeException;

final class AuthService
{
    public function authenticate(string $email, string $password): ?array
    {
        return (new Usuario())->verificarCredenciais($email, $password);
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
