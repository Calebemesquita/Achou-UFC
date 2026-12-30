<?php

declare(strict_types=1);

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use PHPUnit\Framework\TestCase;
use Services\AuthService;

final class AuthServiceTest extends TestCase
{
    public function test_issues_a_short_lived_token_with_the_current_version(): void
    {
        $previousSecret = $_ENV['JWT_SECRET'] ?? null;
        $previousExpiration = $_ENV['JWT_EXPIRATION'] ?? null;
        $_ENV['JWT_SECRET'] = 'test-secret-with-at-least-32-characters';
        $_ENV['JWT_EXPIRATION'] = '1200';

        try {
            $token = (new AuthService())->issueAccessToken([
                'id' => 27,
                'role' => 'admin',
                'token_version' => 4,
            ]);
            $payload = JWT::decode($token, new Key($_ENV['JWT_SECRET'], 'HS256'));

            self::assertSame(27, $payload->sub);
            self::assertSame('admin', $payload->role);
            self::assertSame(4, $payload->token_version);
            self::assertLessThanOrEqual(1200, $payload->exp - $payload->iat);
        } finally {
            if ($previousSecret === null) {
                unset($_ENV['JWT_SECRET']);
            } else {
                $_ENV['JWT_SECRET'] = $previousSecret;
            }

            if ($previousExpiration === null) {
                unset($_ENV['JWT_EXPIRATION']);
            } else {
                $_ENV['JWT_EXPIRATION'] = $previousExpiration;
            }
        }
    }

    public function test_rejects_short_jwt_secrets(): void
    {
        $previousSecret = $_ENV['JWT_SECRET'] ?? null;
        $_ENV['JWT_SECRET'] = 'short';

        try {
            $this->expectException(RuntimeException::class);
            (new AuthService())->issueAccessToken([
                'id' => 27,
                'role' => 'admin',
                'token_version' => 0,
            ]);
        } finally {
            if ($previousSecret === null) {
                unset($_ENV['JWT_SECRET']);
            } else {
                $_ENV['JWT_SECRET'] = $previousSecret;
            }
        }
    }
}
