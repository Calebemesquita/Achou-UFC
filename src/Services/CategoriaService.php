<?php

declare(strict_types=1);

namespace Services;

use DomainException;
use Models\Categoria;
use OutOfBoundsException;

final class CategoriaService
{
    private Categoria $categories;

    public function __construct(?Categoria $categories = null)
    {
        $this->categories = $categories ?? new Categoria();
    }

    public function findAll(): array
    {
        return $this->categories->findAll();
    }

    public function find(int $id): ?array
    {
        return $this->categories->findById($id);
    }

    public function create(string $name): int
    {
        if ($this->categories->existsByNormalizedName($name)) {
            throw new DomainException('Já existe uma categoria cadastrada com este nome.');
        }

        return $this->categories->create($name);
    }

    public function update(int $id, string $name): void
    {
        if (!$this->categories->findById($id)) {
            throw new OutOfBoundsException('Categoria não encontrada.');
        }
        if ($this->categories->existsByNormalizedName($name, $id)) {
            throw new DomainException('Já existe outra categoria com este nome.');
        }

        $this->categories->update($id, $name);
    }

    public function delete(int $id): void
    {
        if (!$this->categories->findById($id)) {
            throw new OutOfBoundsException('Categoria não encontrada para exclusão');
        }

        $this->categories->delete($id);
    }
}
