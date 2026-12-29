<?php

namespace Middlewares;

use Core\Database;
use Exception;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\SignatureInvalidException;
use PDOException;

class AuthMiddleware
{
    public static function handle()
    {
        header('Content-Type: application/json');

        $headers = getallheaders();
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? null;

        if (!$authHeader) {
            http_response_code(401);
            echo json_encode(['error' => 'Token de autenticação não fornecido.']);
            exit;
        }

        if (!preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
            http_response_code(401);
            echo json_encode(['error' => 'Formato de token inválido.']);
            exit;
        }

        $secretKey = $_ENV['JWT_SECRET'] ?? '';
        if ($secretKey === '') {
            http_response_code(500);
            echo json_encode(['error' => 'Configuração de segurança JWT ausente no servidor.']);
            exit;
        }

        try {
            $decoded = JWT::decode($matches[1], new \Firebase\JWT\Key($secretKey, 'HS256'));
        } catch (ExpiredException $exception) {
            http_response_code(401);
            echo json_encode(['error' => 'Sessão expirada. Faça login novamente.']);
            exit;
        } catch (SignatureInvalidException $exception) {
            http_response_code(401);
            echo json_encode(['error' => 'Assinatura do token inválida.']);
            exit;
        } catch (Exception $exception) {
            http_response_code(401);
            echo json_encode(['error' => 'Token inválido ou não autorizado.']);
            exit;
        }

        $userId = filter_var($decoded->sub ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || !isset($decoded->token_version) || !is_int($decoded->token_version)) {
            http_response_code(401);
            echo json_encode(['error' => 'Token inválido ou não autorizado.']);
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
            http_response_code(500);
            echo json_encode(['error' => 'Não foi possível validar a sessão.']);
            exit;
        }

        if ($currentVersion === false || (int) $currentVersion !== $decoded->token_version) {
            http_response_code(401);
            echo json_encode(['error' => 'Esta sessão foi encerrada. Faça login novamente.']);
            exit;
        }

        return $decoded;
    }
}
