<?php

declare(strict_types=1);

namespace Controllers;

use Core\Response;
use Core\Texto;
use Middlewares\AuthMiddleware;

abstract class BaseController
{
    protected function respond(array $payload, int $status = 200): void
    {
        Response::json($payload, $status);
    }

    protected function error(string $message, int $status): void
    {
        $this->respond(['error' => $message], $status);
    }

    protected function currentUser(): object
    {
        return AuthMiddleware::handle();
    }

    protected function requireRole(string $role, string $message): ?object
    {
        $user = $this->currentUser();
        if (($user->role ?? null) === $role) {
            return $user;
        }

        Response::json(['error' => $message], 403);
        return null;
    }

    protected function cleanText(mixed $value, int $limit): string
    {
        if (!is_string($value)) {
            return '';
        }

        $text = Texto::limpar($value);
        return mb_strlen($text) <= $limit ? $text : '';
    }
}
