<?php

declare(strict_types=1);

namespace Services;

use DomainException;
use Models\ItemPerdido;

final class ItemService
{
    public function createItem(
        string $title,
        string $description,
        string $foundDate,
        ?string $photoUrl,
        int $locationId,
        int $categoryId,
        int $registeredBy,
        string $status = 'disponivel'
    ): int {
        $items = new ItemPerdido();
        if ($items->findActiveDuplicate(
            $title,
            $description,
            $foundDate,
            $locationId,
            $categoryId,
            $registeredBy
        )) {
            throw new DomainException(
                'Este item já foi cadastrado com os mesmos dados. Revise a lista antes de reenviar.'
            );
        }

        return $items->create(
            $title,
            $description,
            $foundDate,
            $photoUrl,
            $locationId,
            $categoryId,
            $registeredBy,
            $status
        );
    }

    public function updateItem(
        int $id,
        string $title,
        string $description,
        string $foundDate,
        ?string $photoUrl,
        int $locationId,
        int $categoryId,
        int $registeredBy,
        string $status
    ): bool {
        $items = new ItemPerdido();
        if ($items->findActiveDuplicate(
            $title,
            $description,
            $foundDate,
            $locationId,
            $categoryId,
            $registeredBy,
            $id
        )) {
            throw new DomainException('Já existe outro item ativo com os mesmos dados.');
        }

        return $items->update(
            $id,
            $title,
            $description,
            $foundDate,
            $photoUrl,
            $locationId,
            $categoryId,
            $status
        );
    }
}
