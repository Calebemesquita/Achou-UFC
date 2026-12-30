<?php

declare(strict_types=1);

namespace Validators;

use Core\Texto;

final class ItemValidator
{
    public static function validatePayload(array $data): ?string
    {
        foreach (['titulo', 'descricao', 'status', 'data_encontrado', 'foto_url'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                return "O campo '{$field}' deve ser uma string.";
            }
        }

        if (array_key_exists('foto_base64', $data)
            && $data['foto_base64'] !== ''
            && !is_array($data['foto_base64'])) {
            return "O campo 'foto_base64' deve ser um objeto.";
        }

        foreach (['categoria_id', 'local_id'] as $field) {
            if (isset($data[$field]) && !is_numeric($data[$field])) {
                return "O campo '{$field}' deve ser numérico.";
            }
        }

        return null;
    }

    public static function validateTextFields(array $data): ?string
    {
        if (empty($data['titulo']) || empty($data['categoria_id']) || empty($data['local_id'])) {
            return 'Título, categoria_id e local_id são obrigatórios.';
        }

        if (!is_string($data['titulo'])) {
            return "O campo 'titulo' deve ser uma string.";
        }

        $descriptionValue = $data['descricao'] ?? '';
        if (!is_string($descriptionValue)) {
            return "O campo 'descricao' deve ser uma string.";
        }

        $title = Texto::limpar($data['titulo']);
        $description = Texto::limpar($descriptionValue);

        if (mb_strlen($data['titulo']) > 255 || mb_strlen($title) > 255) {
            return "O campo 'título' não pode ter mais de 255 caracteres.";
        }

        if (mb_strlen($descriptionValue) > 5000 || mb_strlen($description) > 5000) {
            return "O campo 'descrição' não pode ter mais de 5000 caracteres.";
        }

        if (mb_strlen($title) < 3) {
            return 'O título deve ter entre 3 e 255 caracteres.';
        }

        return null;
    }
}
