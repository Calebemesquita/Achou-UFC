<?php

declare(strict_types=1);

namespace Services;

use DomainException;
use Models\Local;
use OutOfBoundsException;

final class LocalService
{
    private Local $locations;

    public function __construct(?Local $locations = null)
    {
        $this->locations = $locations ?? new Local();
    }

    public function findAll(): array
    {
        return $this->locations->findAll();
    }

    public function find(int $id): ?array
    {
        return $this->locations->findById($id);
    }

    public function create(string $name, string $description): int
    {
        if ($this->locations->existsByNormalizedName($name)) {
            throw new DomainException('Já existe um local cadastrado com este nome.');
        }

        return $this->locations->create($name, $description);
    }

    public function update(int $id, string $name, string $description): void
    {
        if (!$this->locations->findById($id)) {
            throw new OutOfBoundsException('Local não encontrado.');
        }
        if ($this->locations->existsByNormalizedName($name, $id)) {
            throw new DomainException('Já existe outro local cadastrado com este nome.');
        }

        $this->locations->update($id, $name, $description);
    }

    public function delete(int $id): void
    {
        if (!$this->locations->findById($id)) {
            throw new OutOfBoundsException('Local não encontrado para exclusão');
        }

        $this->locations->softDelete($id);
    }
}
