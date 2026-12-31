<?php

namespace Controllers;

use Core\Request;
use Exception;
use OutOfBoundsException;
use Services\CategoriaService;

class CategoriaController extends BaseController
{
    public function store(Request $request): void
    {
        if ($this->requireRole('admin', 'Acesso negado, apenas administradores podem criar categorias') === null) {
            return;
        }

        $data = $request->getBody();
        $name = $this->cleanText($data['nome'] ?? null, 120);
        if ($name === '') {
            $this->error('O nome da categoria é obrigatório', 400);
            return;
        }

        try {
            $id = (new CategoriaService())->create($name);
            $this->respond([
                'sucesso' => true,
                'message' => 'Categoria criada com sucesso',
                'id_categoria' => $id,
            ], 201);
        } catch (\DomainException $exception) {
            $this->error($exception->getMessage(), 409);
        } catch (\PDOException $exception) {
            if ($exception->getCode() == 23505 || str_contains($exception->getMessage(), 'uq_categoria_nome')) {
                $this->error('Já existe uma categoria cadastrada com este nome.', 409);
                return;
            }
            error_log('Erro ao criar categoria: ' . $exception->getMessage());
            $this->error('Erro no banco de dados ao criar categoria.', 500);
        } catch (Exception $exception) {
            error_log('Erro ao criar categoria: ' . $exception->getMessage());
            $this->error('Erro interno ao processar a criação da categoria.', 500);
        }
    }

    public function index(Request $request): void
    {
        $this->currentUser();

        try {
            $categories = (new CategoriaService())->findAll();
            $this->respond(['sucesso' => true, 'total' => count($categories), 'data' => $categories]);
        } catch (Exception $exception) {
            error_log('Erro ao listar categorias: ' . $exception->getMessage());
            $this->error('Erro interno ao listar categorias.', 500);
        }
    }

    public function show(Request $request, int $id): void
    {
        $this->currentUser();

        try {
            $category = (new CategoriaService())->find($id);
            if (!$category) {
                $this->error('Categoria não encontrada', 404);
                return;
            }
            $this->respond(['sucesso' => true, 'data' => $category]);
        } catch (Exception $exception) {
            error_log('Erro ao buscar categoria: ' . $exception->getMessage());
            $this->error('Erro interno ao buscar categoria', 500);
        }
    }

    public function update(Request $request, int $id): void
    {
        if ($this->requireRole('admin', 'Acesso negado, apenas administradores podem atualizar categorias') === null) {
            return;
        }

        $data = $request->getBody();
        $name = $this->cleanText($data['nome'] ?? null, 120);
        if ($name === '') {
            $this->error('O nome da categoria é obrigatório', 400);
            return;
        }

        try {
            (new CategoriaService())->update($id, $name);
            $this->respond(['sucesso' => true, 'mensagem' => 'Categoria atualizada com sucesso.']);
        } catch (OutOfBoundsException $exception) {
            $this->error($exception->getMessage(), 404);
        } catch (\DomainException $exception) {
            $this->error($exception->getMessage(), 409);
        } catch (\PDOException $exception) {
            if ($exception->getCode() == 23505 || str_contains($exception->getMessage(), 'uq_categoria_nome')) {
                $this->error('Já existe outra categoria com este nome.', 409);
                return;
            }
            error_log('Erro ao atualizar categoria: ' . $exception->getMessage());
            $this->error('Erro interno ao atualizar categoria.', 500);
        } catch (Exception $exception) {
            error_log('Erro ao atualizar categoria: ' . $exception->getMessage());
            $this->error('Erro interno ao processar a atualização.', 500);
        }
    }

    public function destroy(Request $request, int $id): void
    {
        if ($this->requireRole('admin', 'Acesso negado, apenas administradores podem deletar categorias') === null) {
            return;
        }

        try {
            (new CategoriaService())->delete($id);
            $this->respond(['sucesso' => true, 'message' => 'Categoria deletada com sucesso']);
        } catch (OutOfBoundsException $exception) {
            $this->error($exception->getMessage(), 404);
        } catch (\PDOException $exception) {
            if ($exception->getCode() == 23503) {
                $this->error(
                    'Categoria em uso por itens cadastrados. Edite ou arquive esses itens antes de excluir.',
                    409
                );
                return;
            }
            error_log('Erro ao deletar categoria: ' . $exception->getMessage());
            $this->error('Erro interno ao deletar a categoria', 500);
        } catch (Exception $exception) {
            error_log('Erro ao deletar categoria: ' . $exception->getMessage());
            $this->error('Erro interno ao deletar a categoria', 500);
        }
    }
}
