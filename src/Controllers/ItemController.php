<?php

namespace Controllers;

use Core\Request;
use Core\Paginator;
use Entity\ItemStatus;
use Exception;
use Services\ItemService;

class ItemController extends BaseController
{
    public function store(Request $request): void
    {

        $usuarioLogado = $this->requireRole('admin', 'Apenas administradores podem registrar itens.');
        if ($usuarioLogado === null) {
            return;
        }

        try {
            $id = (new ItemService())->createFromPayload($request->getBody(), (int) $usuarioLogado->sub);

            $this->respond(['sucesso' => true, 'mensagem' => 'Item registrado com sucesso.', 'id' => $id], 201);
        } catch (\DomainException $e) {
            $this->respond(['error' => $e->getMessage()], 409);
        } catch (\InvalidArgumentException $e) {
            $this->respond(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            error_log('Erro de storage ao criar item: ' . $e->getMessage());
            $this->respond(['error' => $e->getMessage()], 502);
        } catch (Exception $e) {
            error_log('Erro ao criar item: ' . $e->getMessage());
            $this->respond(['error' => 'Erro interno ao salvar o item.'], 500);
        }
    }

    public function index(Request $request): void
    {

        $this->currentUser();

        $query = $request->getQuery();

        $pagination = Paginator::fromQuery($query);
        $page = $pagination['page'];
        $limit = $pagination['limit'];
        $offset = $pagination['offset'];

        $filtros = [];

        if (!empty($query['status'])) {
            $statusFiltro = ItemStatus::normalize($query['status']);
            if (ItemStatus::isValid($statusFiltro)) {
                $filtros['status'] = $statusFiltro;
            }
        }

        if (!empty($query['categoria_id'])) {
            $filtros['categoria_id'] = (int) $query['categoria_id'];
        }

        if (!empty($query['local_id'])) {
            $filtros['local_id'] = (int) $query['local_id'];
        }

        if (!empty($query['busca'])) {
            $filtros['busca'] = $this->cleanText($query['busca'], 120);
        }

        try {
            $result = (new ItemService())->listItems($limit, $offset, $filtros);

            $this->respond([
                'sucesso'           => true,
                'paginacao' => Paginator::metadata($result['total'], $page, $limit),
                'filtros_aplicados' => $filtros,
                'data'              => $result['data'],
            ], 200);
        } catch (Exception $e) {
            error_log('Erro ao listar itens: ' . $e->getMessage());
            $this->respond(['error' => 'Erro interno ao listar itens.'], 500);
        }
    }

    public function show(Request $request, int $id): void
    {

        $this->currentUser();

        try {
            $item = (new ItemService())->findActive($id);
            if ($item === null) {
                $this->respond(['error' => 'Item não encontrado.'], 404);
                return;
            }

            $this->respond(['sucesso' => true, 'data' => $item], 200);
        } catch (Exception $e) {
            error_log('Erro ao buscar item: ' . $e->getMessage());
            $this->respond(['error' => 'Erro interno ao buscar detalhes do item.'], 500);
        }
    }

    public function update(Request $request, int $id): void
    {

        if ($this->requireRole('admin', 'Apenas administradores podem editar itens.') === null) {
            return;
        }

        try {
            $updated = (new ItemService())->updateFromPayload($id, $request->getBody());
            if ($updated === null) {
                $this->respond(['error' => 'Item não encontrado.'], 404);
                return;
            }

            $this->respond(['sucesso' => true, 'mensagem' => 'Item atualizado com sucesso.'], 200);
        } catch (\DomainException $e) {
            $this->respond(['error' => $e->getMessage()], 409);
        } catch (\InvalidArgumentException $e) {
            $this->respond(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            error_log('Erro de storage ao atualizar item: ' . $e->getMessage());
            $this->respond(['error' => $e->getMessage()], 502);
        } catch (Exception $e) {
            error_log('Erro ao atualizar item: ' . $e->getMessage());
            $this->respond(['error' => 'Erro interno ao atualizar item.'], 500);
        }
    }

    public function destroy(Request $request, int $id): void
    {

        if ($this->requireRole('admin', 'Acesso negado.') === null) {
            return;
        }

        try {
            if (!(new ItemService())->archive($id)) {
                $this->respond(['error' => 'Item não encontrado.'], 404);
                return;
            }

            $this->respond(['sucesso' => true, 'mensagem' => 'Item arquivado com sucesso.'], 200);
        } catch (Exception $e) {
            error_log('Erro ao arquivar item: ' . $e->getMessage());
            $this->respond(['error' => 'Erro ao arquivar item.'], 500);
        }
    }

}
