<?php

declare(strict_types=1);

namespace Core;

final class Paginator
{
    /** @return array{page: int, limit: int, offset: int} */
    public static function fromQuery(array $query, int $defaultLimit = 20, int $maxLimit = 100): array
    {
        $page = max(1, (int) ($query['page'] ?? 1));
        $limit = (int) ($query['limit'] ?? $defaultLimit);
        if ($limit < 1 || $limit > $maxLimit) {
            $limit = $defaultLimit;
        }

        return [
            'page' => $page,
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
        ];
    }

    /** @return array{total_registros: int, pagina_atual: int, limite_por_pagina: int, total_paginas: int} */
    public static function metadata(int $total, int $page, int $limit): array
    {
        return [
            'total_registros' => $total,
            'pagina_atual' => $page,
            'limite_por_pagina' => $limit,
            'total_paginas' => (int) ceil($total / $limit),
        ];
    }
}
