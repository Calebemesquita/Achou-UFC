<?php

namespace Controllers;

use Core\Request;
use Core\Texto;
use Core\Response;
use Middlewares\AuthMiddleware;
use Exception;
use Models\ItemPerdido;
use Models\Categoria;
use Models\Local;
use Services\ItemPhotoService;
use Services\ItemService;
use Validators\ItemValidator;

class ItemController
{
    private const STATUS_VALIDOS = ['disponivel', 'devolvido', 'arquivado', 'em_analise'];
    private const STATUS_CRIACAO = ['disponivel'];

    public function store(Request $request): void
    {
        header('Content-Type: application/json');

        $usuarioLogado = AuthMiddleware::handle();

        if ($usuarioLogado->role !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Apenas administradores podem registrar itens.']);
            return;
        }

        $dados = $request->getBody();
        $validationError = ItemValidator::validatePayload($dados);
        if ($validationError !== null) {
            Response::json(['error' => $validationError], 400);
            return;
        }

        $validationError = ItemValidator::validateTextFields($dados);
        if ($validationError !== null) {
            Response::json(['error' => $validationError], 400);
            return;
        }

        $titulo = $this->sanitizarTexto($dados['titulo'], 255);
        $descricao = $this->sanitizarTexto($dados['descricao'] ?? '', 5000);

        $statusRaw = isset($dados['status']) ? trim((string)$dados['status']) : 'disponivel';

        if (!in_array($statusRaw, self::STATUS_CRIACAO, true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Status inválido ou em maiúsculas. Use estritamente: disponivel.']);
            return;
        }

        $categoria_id   = (int) $dados['categoria_id'];
        $local_id       = (int) $dados['local_id'];
        $registrado_por = (int) $usuarioLogado->sub;

        if ($categoria_id <= 0 || $local_id <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'categoria_id e local_id devem ser números inteiros positivos.']);
            return;
        }
        $categoriaModel = new \Models\Categoria();
        if (!$categoriaModel->findById($categoria_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'categoria_id informado não existe.']);
            return;
        }

        $localModel = new \Models\Local();
        if (!$localModel->findById($local_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'local_id informado não existe.']);
            return;
        }

        $data_encontrado = date('Y-m-d');
        if (array_key_exists('data_encontrado', $dados)) {
            $data_raw = trim((string) $dados['data_encontrado']);
            if ($data_raw === '') {
                http_response_code(400);
                echo json_encode(['error' => 'Data não pode ser vazia.']);
                return;
            }
            $d = \DateTime::createFromFormat('!Y-m-d', $data_raw);
            if (!$d || $d->format('Y-m-d') !== $data_raw) {
                http_response_code(400);
                echo json_encode(['error' => 'Formato de data inválido. Use AAAA-MM-DD.']);
                return;
            }
            if ($d > new \DateTime('today')) {
                http_response_code(400);
                echo json_encode(['error' => 'A data em que o item foi encontrado não pode ser no futuro.']);
                return;
            }
            $data_encontrado = $data_raw;
        }

        try {
            $foto_url = (new ItemPhotoService())->resolve($dados);
            $id = (new ItemService())->createItem(
                $titulo,
                $descricao,
                $data_encontrado,
                $foto_url,
                $local_id,
                $categoria_id,
                $registrado_por,
                $statusRaw
            );

            http_response_code(201);
            echo json_encode(['sucesso' => true, 'mensagem' => 'Item registrado com sucesso.', 'id' => $id]);
        } catch (\DomainException $e) {
            http_response_code(409);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (\RuntimeException $e) {
            error_log('Erro de storage ao criar item: ' . $e->getMessage());
            http_response_code(502);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (Exception $e) {
            error_log('Erro ao criar item: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Erro interno ao salvar o item.']);
        }
    }

    public function index(Request $request): void
    {
        header('Content-Type: application/json');

        AuthMiddleware::handle();

        $query = $request->getQuery();

        $page  = isset($query['page']) ? (int) $query['page'] : 1;
        $limit = isset($query['limit']) ? (int) $query['limit'] : 20;

        if ($page < 1) {
            $page = 1;
        }
        if ($limit < 1 || $limit > 100) {
            $limit = 20;
        }

        $offset = ($page - 1) * $limit;

        $filtros = [];

        if (!empty($query['status'])) {
            $statusFiltro = $this->normalizarStatus($query['status']);
            if (in_array($statusFiltro, self::STATUS_VALIDOS, true)) {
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
            $filtros['busca'] = $this->sanitizarTexto($query['busca'], 120);
        }

        $itemModel = new ItemPerdido();

        try {
            $total = $itemModel->countFiltered($filtros);
            $itens = $itemModel->findAllWithDetails($limit, $offset, $filtros);

            http_response_code(200);
            echo json_encode([
                'sucesso'           => true,
                'paginacao'         => [
                    'total_registros'   => $total,
                    'pagina_atual'      => $page,
                    'limite_por_pagina' => $limit,
                    'total_paginas'     => (int) ceil($total / $limit),
                ],
                'filtros_aplicados' => $filtros,
                'data'              => $itens,
            ]);
        } catch (Exception $e) {
            error_log('Erro ao listar itens: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Erro interno ao listar itens.']);
        }
    }

    public function show(Request $request, int $id): void
    {
        header('Content-Type: application/json');

        AuthMiddleware::handle();

        $itemModel = new ItemPerdido();

        try {
            $item = $itemModel->findById($id);


            if (!$item || trim($item['status']) === 'arquivado') {
                http_response_code(404);
                echo json_encode(['error' => 'Item não encontrado.']);
                return;
            }

            http_response_code(200);
            echo json_encode(['sucesso' => true, 'data' => $item]);
        } catch (Exception $e) {
            error_log('Erro ao buscar item: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Erro interno ao buscar detalhes do item.']);
        }
    }

    public function update(Request $request, int $id): void
    {
        header('Content-Type: application/json');

        $usuarioLogado = AuthMiddleware::handle();

        if ($usuarioLogado->role !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Apenas administradores podem editar itens.']);
            return;
        }

        $dados     = $request->getBody();
        $validationError = ItemValidator::validatePayload($dados);
        if ($validationError !== null) {
            Response::json(['error' => $validationError], 400);
            return;
        }

        $itemModel = new ItemPerdido();

        $itemAtual = $itemModel->findById($id);
        if (!$itemAtual || trim($itemAtual['status']) === 'arquivado') {
            http_response_code(404);
            echo json_encode(['error' => 'Item não encontrado.']);
            return;
        }

        $validationError = ItemValidator::validateTextFields($dados);
        if ($validationError !== null) {
            Response::json(['error' => $validationError], 400);
            return;
        }

        $titulo = $this->sanitizarTexto($dados['titulo'], 255);
        $descricao = $this->sanitizarTexto($dados['descricao'] ?? '', 5000);
        $categoria_id = (int) $dados['categoria_id'];
        $local_id     = (int) $dados['local_id'];

        if ($categoria_id <= 0 || $local_id <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'categoria_id e local_id devem ser números inteiros positivos.']);
            return;
        }

        $categoriaModel = new Categoria();
        if (!$categoriaModel->findById($categoria_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'categoria_id informado não existe.']);
            return;
        }

        $localModel = new Local();
        if (!$localModel->findById($local_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'local_id informado não existe.']);
            return;
        }

        $status = $itemAtual['status'];
        if (!empty($dados['status'])) {
            $statusRaw = $this->normalizarStatus($dados['status']);
            if (!in_array($statusRaw, self::STATUS_VALIDOS, true)) {
                http_response_code(400);
                echo json_encode(['error' => 'Status do item inválido. Use: ' . implode(', ', self::STATUS_VALIDOS)]);
                return;
            }

            if ($statusRaw !== $this->normalizarStatus($itemAtual['status'])) {
                http_response_code(409);
                echo json_encode(['error' => 'O status do item só pode ser alterado pelo fluxo de reivindicação.']);
                return;
            }
        }

        if (!empty($dados['data_encontrado'])) {
            $data_raw = trim($dados['data_encontrado']);
            $d        = \DateTime::createFromFormat('!Y-m-d', $data_raw);
            if (!$d || $d->format('Y-m-d') !== $data_raw) {
                http_response_code(400);
                echo json_encode(['error' => 'Formato de data inválido. Use AAAA-MM-DD.']);
                return;
            }
            if ($d > new \DateTime('today')) {
                http_response_code(400);
                echo json_encode(['error' => 'A data em que o item foi encontrado não pode ser no futuro.']);
                return;
            }
            $data_encontrado = $data_raw;
        } else {
            $data_encontrado = $itemAtual['data_encontrado'];
        }

        try {
            if (array_key_exists('foto_base64', $dados) || array_key_exists('foto_url', $dados)) {
                if (array_key_exists('foto_url', $dados) && empty($dados['foto_url']) && !array_key_exists('foto_base64', $dados)) {
                    $foto_url = null;
                } else {
                    $foto_url = (new ItemPhotoService())->resolve($dados);
                }
            } else {
                $foto_url = $itemAtual['foto_url'];
            }

            (new ItemService())->updateItem(
                $id,
                $titulo,
                $descricao,
                $data_encontrado,
                $foto_url,
                $local_id,
                $categoria_id,
                (int) $itemAtual['registrado_por'],
                $status
            );

            http_response_code(200);
            echo json_encode(['sucesso' => true, 'mensagem' => 'Item atualizado com sucesso.']);
        } catch (\DomainException $e) {
            http_response_code(409);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (\RuntimeException $e) {
            error_log('Erro de storage ao atualizar item: ' . $e->getMessage());
            http_response_code(502);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (Exception $e) {
            error_log('Erro ao atualizar item: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Erro interno ao atualizar item.']);
        }
    }

    public function destroy(Request $request, int $id): void
    {
        header('Content-Type: application/json');

        $usuarioLogado = AuthMiddleware::handle();

        if ($usuarioLogado->role !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado.']);
            return;
        }

        $itemModel = new ItemPerdido();

        try {
            $itemAtual = $itemModel->findById($id);
            if (!$itemAtual) {
                http_response_code(404);
                echo json_encode(['error' => 'Item não encontrado.']);
                return;
            }

            if (trim($itemAtual['status']) === 'arquivado') {
                http_response_code(404);
                echo json_encode(['error' => 'Item não encontrado.']);
                return;
            }

            $itemModel->updateStatus($id, 'arquivado');
            http_response_code(200);
            echo json_encode(['sucesso' => true, 'mensagem' => 'Item arquivado com sucesso.']);
        } catch (Exception $e) {
            error_log('Erro ao arquivar item: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao arquivar item.']);
        }
    }

    /**
     * Valida e sanitiza uma URL de foto.
     *
     * @return string|null|false  string = URL válida, null = sem foto, false = URL inválida
     */
    private function sanitizarTexto(mixed $valor, int $limite): string
    {
        if (!is_string($valor)) {
            return '';
        }

        $texto = Texto::limpar($valor);

        if (mb_strlen($texto) > $limite) {
            return '';
        }

        return $texto;
    }

    private function normalizarStatus(mixed $status): string
    {
        if (!is_string($status)) {
            return '';
        }

        $status = strtolower(trim(strip_tags($status)));
        $status = str_replace('í', 'i', $status);

        return match ($status) {
            'disponível', 'disponivel' => 'disponivel',
            'reivindicado' => 'em_analise',
            'entregue' => 'devolvido',
            default => $status,
        };
    }

}
