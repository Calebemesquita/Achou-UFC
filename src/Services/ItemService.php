<?php

declare(strict_types=1);

namespace Services;

use DomainException;
use DateTime;
use Entity\ItemStatus;
use Core\Texto;
use InvalidArgumentException;
use Models\Categoria;
use Models\ItemPerdido;
use Models\Local;
use Validators\ItemValidator;

final class ItemService
{
    /** @return array{total: int, data: array} */
    public function listItems(int $limit, int $offset, array $filters): array
    {
        $items = new ItemPerdido();

        return [
            'total' => $items->countFiltered($filters),
            'data' => $items->findAllWithDetails($limit, $offset, $filters),
        ];
    }

    public function findActive(int $id): ?array
    {
        $item = (new ItemPerdido())->findById($id);
        if (!$item || trim($item['status']) === ItemStatus::ARCHIVED) {
            return null;
        }

        return $item;
    }

    public function archive(int $id): bool
    {
        $item = $this->findActive($id);
        if ($item === null) {
            return false;
        }

        return (new ItemPerdido())->updateStatus($id, ItemStatus::ARCHIVED);
    }

    public function createFromPayload(array $data, int $registeredBy): int
    {
        $this->validatePayload($data);
        $this->validateTextFields($data);

        $title = $this->cleanText($data['titulo'], 255);
        $description = $this->cleanText($data['descricao'] ?? '', 5000);
        $status = isset($data['status']) ? trim($data['status']) : 'disponivel';
        if ($status !== 'disponivel') {
            throw new InvalidArgumentException('Status inválido ou em maiúsculas. Use estritamente: disponivel.');
        }

        $categoryId = (int) $data['categoria_id'];
        $locationId = (int) $data['local_id'];
        $this->validateReferences($categoryId, $locationId);

        $foundDate = $this->resolveFoundDate($data, null);
        $photoUrl = (new ItemPhotoService())->resolve($data);

        return $this->createItem(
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

    public function updateFromPayload(int $id, array $data): ?bool
    {
        $this->validatePayload($data);

        $items = new ItemPerdido();
        $currentItem = $items->findById($id);
        if (!$currentItem || trim($currentItem['status']) === 'arquivado') {
            return null;
        }
        $this->validateTextFields($data);

        $title = $this->cleanText($data['titulo'], 255);
        $description = $this->cleanText($data['descricao'] ?? '', 5000);
        $categoryId = (int) $data['categoria_id'];
        $locationId = (int) $data['local_id'];
        $this->validateReferences($categoryId, $locationId);

        $status = $currentItem['status'];
        if (!empty($data['status'])) {
            $requestedStatus = ItemStatus::normalize($data['status']);
            if (!ItemStatus::isValid($requestedStatus)) {
                throw new InvalidArgumentException(
                    'Status do item inválido. Use: ' . implode(', ', ItemStatus::VALID_STATUSES)
                );
            }
            if ($requestedStatus !== ItemStatus::normalize($currentItem['status'])) {
                throw new DomainException('O status do item só pode ser alterado pelo fluxo de reivindicação.');
            }
        }

        $foundDate = $this->resolveFoundDate($data, $currentItem['data_encontrado']);
        $photoUrl = $currentItem['foto_url'];
        if (array_key_exists('foto_base64', $data) || array_key_exists('foto_url', $data)) {
            if (array_key_exists('foto_url', $data)
                && empty($data['foto_url'])
                && !array_key_exists('foto_base64', $data)) {
                $photoUrl = null;
            } else {
                $photoUrl = (new ItemPhotoService())->resolve($data);
            }
        }

        return $this->updateItem(
            $id,
            $title,
            $description,
            $foundDate,
            $photoUrl,
            $locationId,
            $categoryId,
            (int) $currentItem['registrado_por'],
            $status
        );
    }

    private function validatePayload(array $data): void
    {
        $error = ItemValidator::validatePayload($data);
        if ($error !== null) {
            throw new InvalidArgumentException($error);
        }
    }

    private function validateTextFields(array $data): void
    {
        $error = ItemValidator::validateTextFields($data);
        if ($error !== null) {
            throw new InvalidArgumentException($error);
        }
    }

    private function validateReferences(int $categoryId, int $locationId): void
    {
        if ($categoryId <= 0 || $locationId <= 0) {
            throw new InvalidArgumentException('categoria_id e local_id devem ser números inteiros positivos.');
        }
        if (!(new Categoria())->findById($categoryId)) {
            throw new InvalidArgumentException('categoria_id informado não existe.');
        }
        if (!(new Local())->findById($locationId)) {
            throw new InvalidArgumentException('local_id informado não existe.');
        }
    }

    private function resolveFoundDate(array $data, ?string $fallback): string
    {
        if (!array_key_exists('data_encontrado', $data)) {
            return $fallback ?? date('Y-m-d');
        }
        if ($fallback !== null && empty($data['data_encontrado'])) {
            return $fallback;
        }

        $rawDate = trim((string) ($data['data_encontrado'] ?? ''));
        if ($rawDate === '') {
            throw new InvalidArgumentException('Data não pode ser vazia.');
        }

        $date = DateTime::createFromFormat('!Y-m-d', $rawDate);
        if (!$date || $date->format('Y-m-d') !== $rawDate) {
            throw new InvalidArgumentException('Formato de data inválido. Use AAAA-MM-DD.');
        }
        if ($date > new DateTime('today')) {
            throw new InvalidArgumentException('A data em que o item foi encontrado não pode ser no futuro.');
        }

        return $rawDate;
    }

    private function cleanText(mixed $value, int $limit): string
    {
        if (!is_string($value)) {
            return '';
        }
        $text = Texto::limpar($value);
        return mb_strlen($text) <= $limit ? $text : '';
    }

    private function createItem(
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

    private function updateItem(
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
