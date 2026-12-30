<?php

namespace Middlewares;

use Core\Database;
use Core\Response;
use Exception;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\SignatureInvalidException;
use PDOException;

class AuthMiddleware
{
    public static function handle()
    {
        $headers = getallheaders();
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? null;

        if (!$authHeader) {
            Response::json(['error' => 'Token de autenticação não fornecido.'], 401);
            exit;
        }

        if (!preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
            Response::json(['error' => 'Formato de token inválido.'], 401);
            exit;
        }

        $secretKey = $_ENV['JWT_SECRET'] ?? '';
        if ($secretKey === '') {
            Response::json(['error' => 'Configuração de segurança JWT ausente no servidor.'], 500);
            exit;
        }

        try {
            $decoded = JWT::decode($matches[1], new \Firebase\JWT\Key($secretKey, 'HS256'));
        } catch (ExpiredException $exception) {
            Response::json(['error' => 'Sessão expirada. Faça login novamente.'], 401);
            exit;
        } catch (SignatureInvalidException $exception) {
            Response::json(['error' => 'Assinatura do token inválida.'], 401);
            exit;
        } catch (Exception $exception) {
            Response::json(['error' => 'Token inválido ou não autorizado.'], 401);
            exit;
        }

        $userId = filter_var($decoded->sub ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || !isset($decoded->token_version) || !is_int($decoded->token_version)) {
            Response::json(['error' => 'Token inválido ou não autorizado.'], 401);
            exit;
        }

        try {
            $statement = Database::getConnection()->prepare(
                'SELECT token_version FROM usuario WHERE id = :id'
            );
            $statement->execute(['id' => $userId]);
            $currentVersion = $statement->fetchColumn();
        } catch (PDOException $exception) {
            error_log('AuthMiddleware: falha ao validar a sessão — ' . $exception->getMessage());
            Response::json(['error' => 'Não foi possível validar a sessão.'], 500);
            exit;
        }

        if ($currentVersion === false || (int) $currentVersion !== $decoded->token_version) {
            Response::json(['error' => 'Esta sessão foi encerrada. Faça login novamente.'], 401);
            exit;
        }

        return $decoded;
    }
}
