<?php

namespace Controllers;

use Core\Request;
use Exception;
use OutOfBoundsException;
use Services\LocalService;

class LocalController extends BaseController
{
    public function createLocal(Request $request): void
    {
        if ($this->requireRole('admin', 'Acesso negado, apenas administradores podem acessar.') === null) {
            return;
        }

        $data = $request->getBody();
        $name = $this->cleanText($data['nome_local'] ?? null, 150);
        $description = $this->cleanText($data['descricao'] ?? '', 500);
        if ($name === '') {
            $this->error('O nome do local é obrigatório.', 400);
            return;
        }

        try {
            $id = (new LocalService())->create($name, $description);
            $this->respond([
                'sucesso' => true,
                'message' => 'Local cadastrado com sucesso',
                'id_local' => $id,
            ], 201);
        } catch (\DomainException $exception) {
            $this->error($exception->getMessage(), 409);
        } catch (\PDOException $exception) {
            if ($exception->getCode() == 23505 || str_contains($exception->getMessage(), 'uq_local_nome')) {
                $this->error('Já existe um local cadastrado com este nome.', 409);
                return;
            }
            error_log('Erro ao criar local: ' . $exception->getMessage());
            $this->error('Erro no banco de dados ao salvar o local.', 500);
        } catch (Exception $exception) {
            error_log('Erro ao criar local: ' . $exception->getMessage());
            $this->error('Erro interno ao salvar o local.', 500);
        }
    }

    public function listLocal(Request $request): void
    {
        $this->currentUser();

        try {
            $locations = (new LocalService())->findAll();
            $this->respond(['sucesso' => true, 'total' => count($locations), 'data' => $locations]);
        } catch (Exception $exception) {
            error_log('Erro ao listar locais: ' . $exception->getMessage());
            $this->error('Erro interno ao buscar locais.', 500);
        }
    }

    public function show(Request $request, int $id): void
    {
        $this->currentUser();

        try {
            $location = (new LocalService())->find($id);
            if (!$location) {
                $this->error('Local não encontrado', 404);
                return;
            }
            $this->respond(['sucesso' => true, 'data' => $location]);
        } catch (Exception $exception) {
            error_log('Erro ao buscar local: ' . $exception->getMessage());
            $this->error('Erro interno ao buscar local', 500);
        }
    }

    public function update(Request $request, int $id): void
    {
        if ($this->requireRole('admin', 'Acesso negado, apenas administradores podem atualizar locais.') === null) {
            return;
        }

        $data = $request->getBody();
        $name = $this->cleanText($data['nome_local'] ?? null, 150);
        $description = $this->cleanText($data['descricao'] ?? '', 500);
        if ($name === '') {
            $this->error('O nome do local é obrigatório.', 400);
            return;
        }

        try {
            (new LocalService())->update($id, $name, $description);
            $this->respond(['sucesso' => true, 'mensagem' => 'Local atualizado com sucesso.']);
        } catch (OutOfBoundsException $exception) {
            $this->error($exception->getMessage(), 404);
        } catch (\DomainException $exception) {
            $this->error($exception->getMessage(), 409);
        } catch (\PDOException $exception) {
            if ($exception->getCode() == 23505 || str_contains($exception->getMessage(), 'uq_local_nome')) {
                $this->error('Já existe outro local cadastrado com este nome.', 409);
                return;
            }
            error_log('Erro ao atualizar local: ' . $exception->getMessage());
            $this->error('Erro interno ao atualizar local.', 500);
        } catch (Exception $exception) {
            error_log('Erro ao atualizar local: ' . $exception->getMessage());
            $this->error('Erro interno ao processar a atualização.', 500);
        }
    }

    public function destroy(Request $request, int $id): void
    {
        if ($this->requireRole('admin', 'Acesso negado, apenas administradores podem deletar locais') === null) {
            return;
        }

        try {
            (new LocalService())->delete($id);
            $this->respond(['sucesso' => true, 'message' => 'Local deletado com sucesso']);
        } catch (OutOfBoundsException $exception) {
            $this->error($exception->getMessage(), 404);
        } catch (Exception $exception) {
            error_log('Erro ao deletar local: ' . $exception->getMessage());
            $this->error('Erro interno ao deletar o local', 500);
        }
    }
}
