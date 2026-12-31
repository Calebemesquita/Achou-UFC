<?php

namespace Controllers;

use Core\Paginator;
use Core\Request;
use Core\Texto;
use Exception;
use Services\ReivindicacaoService;
use Services\ReivindicacaoNotificationService;

class ReivindicacaoController extends BaseController
{
    public function store(Request $request): void
    {
        $usuarioLogado = $this->requireRole('aluno', 'Apenas alunos podem reivindicar itens.');
        if ($usuarioLogado === null) {
            return;
        }

        $dados = $request->getBody();
        if (isset($dados['aluno_id']) && (int) $dados['aluno_id'] !== (int) $usuarioLogado->sub) {
            $this->respond(['error' => 'Violação de segurança: aluno_id não pode ser forjado.'], 403);
            return;
        }
        if (!isset($dados['item_id']) || !is_int($dados['item_id']) || $dados['item_id'] <= 0) {
            $this->respond(['error' => 'O ID do item é obrigatório e deve ser um número inteiro estrito positivo.'], 400);
            return;
        }

        $item_id  = $dados['item_id'];
        $aluno_id = (int) $usuarioLogado->sub;


        try {
            $id_reivindicacao = (new ReivindicacaoService())->submit($item_id, $aluno_id);

            $this->respond([
                'sucesso'          => true,
                'mensagem'         => 'Reivindicação enviada com sucesso e está em análise.',
                'id_reivindicacao' => $id_reivindicacao,
            ], 201);

        } catch (\PDOException $e) {
            if ($e->getCode() == 23505 || str_contains($e->getMessage(), 'uq_reivindicacao_ativa')) {
                $this->respond(['error' => 'Você já enviou uma reivindicação pendente para este item.'], 409);
                return;
            }
            error_log('Erro de BD (Reivindicação store): ' . $e->getMessage());
            $this->respond(['error' => 'Erro no banco de dados ao processar reivindicação.'], 500);

        } catch (\InvalidArgumentException $e) {
            $this->respond(['error' => $e->getMessage()], 400);

        } catch (\DomainException $e) {
            $this->respond(['error' => $e->getMessage()], 409);

        } catch (\Exception $e) {
            error_log('Erro interno (Reivindicação store): ' . $e->getMessage());
            $this->respond(['error' => 'Erro interno ao processar a reivindicação.'], 500);
        }
    }

    public function index(Request $request): void
    {
        $usuarioLogado = $this->currentUser();

        $query = $request->getQuery();

        $pagination = Paginator::fromQuery($query);
        $page = $pagination['page'];
        $limit = $pagination['limit'];
        $offset = $pagination['offset'];

        $filtros = [];

        if (!empty($query['status_reivindicacao'])) {
            $statusFiltro = strtolower(Texto::limpar($query['status_reivindicacao']));
            if (in_array($statusFiltro, ['pendente', 'aprovado', 'recusado'], true)) {
                $filtros['status_reivindicacao'] = $statusFiltro;
            }
        }

        if ($usuarioLogado->role !== 'admin') {
            $this->respond(['error' => 'Acesso negado.'], 403);
            return;
        }

        if (!empty($query['aluno_id'])) {
            $filtros['aluno_id'] = (int) $query['aluno_id'];
        }

        try {
            $result = (new ReivindicacaoService())->listClaims($limit, $offset, $filtros);

            $this->respond([
                'sucesso'           => true,
                'paginacao' => Paginator::metadata($result['total'], $page, $limit),
                'filtros_aplicados' => $filtros,
                'data'              => $result['data'],
            ], 200);
        } catch (Exception $e) {
            error_log('Erro ao listar reivindicações: ' . $e->getMessage());
            $this->respond(['error' => 'Erro interno ao buscar reivindicações.'], 500);
        }
    }

    public function updateStatus(Request $request, int $id): void
    {

        if ($this->requireRole('admin', 'Apenas administradores podem avaliar reivindicações.') === null) {
            return;
        }

        $dados = $request->getBody();

        $statusBruto = $dados['status'] ?? $dados['status_reivindicacao'] ?? '';
        $novo_status = is_string($statusBruto) ? Texto::limpar($statusBruto) : '';


        if (!in_array($novo_status, ['aprovado', 'recusado'], true)) {
            $this->respond(['error' => 'Status inválido. Use: aprovado ou recusado.'], 400);
            return;
        }

        try {
            $reivindicacao = (new ReivindicacaoService())->review($id, $novo_status);
            $status_item = ($novo_status === 'aprovado') ? 'devolvido' : 'disponivel';
            (new ReivindicacaoNotificationService())->notifyReview((int) $reivindicacao['aluno_id'], $novo_status);

            $this->respond([
                'sucesso'  => true,
                'mensagem' => "Reivindicação marcada como {$novo_status} e item atualizado para {$status_item}.",
            ], 200);

        } catch (\InvalidArgumentException $e) {
            $this->respond(['error' => $e->getMessage()], 400);
        } catch (\OutOfBoundsException $e) {
            $this->respond(['error' => $e->getMessage()], 404);
        } catch (\LogicException $e) {
            $this->respond(['error' => $e->getMessage()], 409);
        } catch (Exception $e) {
            error_log('Erro no updateStatus de reivindicação: ' . $e->getMessage());
            $this->respond(['error' => 'Erro interno ao processar a avaliação.'], 500);
        }
    }

    public function minhas(Request $request): void
    {
        $usuarioLogado = $this->currentUser();

        $reivindicacoes = (new ReivindicacaoService())->listForStudent((int) $usuarioLogado->sub);

        $this->respond(['sucesso' => true, 'data' => $reivindicacoes], 200);
    }
}
