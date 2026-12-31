<?php

declare(strict_types=1);

namespace Entity;

final class ItemStatus
{
    public const AVAILABLE = 'disponivel';
    public const RETURNED = 'devolvido';
    public const ARCHIVED = 'arquivado';
    public const UNDER_REVIEW = 'em_analise';

    public const VALID_STATUSES = [
        self::AVAILABLE,
        self::RETURNED,
        self::ARCHIVED,
        self::UNDER_REVIEW,
    ];

    public static function normalize(mixed $status): string
    {
        if (!is_string($status)) {
            return '';
        }

        $status = strtolower(trim(strip_tags($status)));
        $status = str_replace('í', 'i', $status);

        return match ($status) {
            'disponível', self::AVAILABLE => self::AVAILABLE,
            'reivindicado' => self::UNDER_REVIEW,
            'entregue' => self::RETURNED,
            default => $status,
        };
    }

    public static function isValid(string $status): bool
    {
        return in_array($status, self::VALID_STATUSES, true);
    }
}
