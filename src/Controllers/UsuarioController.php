<?php

namespace Controllers;

use Core\Paginator;
use Core\Request;
use Core\Texto;
use Exception;
use Services\UsuarioService;

class UsuarioController extends BaseController
{
    public function index(Request $request): void
    {
        if ($this->requireRole('admin', 'Acesso negado. Apenas administradores podem listar usuários.') === null) {
            return;
        }

        $query = $request->getQuery();
        $pagination = Paginator::fromQuery($query);
        $page = $pagination['page'];
        $limit = $pagination['limit'];
        $offset = $pagination['offset'];
        $filters = [];

        if (is_string($query['role'] ?? null) && $query['role'] !== '') {
            $role = strtolower(htmlspecialchars(strip_tags($query['role']), ENT_QUOTES, 'UTF-8'));
            if (in_array($role, ['admin', 'aluno'], true)) {
                $filters['role'] = $role;
            }
        }
        if (is_string($query['busca'] ?? null) && $query['busca'] !== '') {
            $filters['busca'] = Texto::limpar($query['busca']);
        }

        try {
            $result = (new UsuarioService())->listUsers($limit, $offset, $filters);
            $this->respond([
                'sucesso' => true,
                'paginacao' => Paginator::metadata($result['total'], $page, $limit),
                'filtros_aplicados' => $filters,
                'data' => $result['data'],
            ]);
        } catch (Exception $exception) {
            error_log('Erro ao listar usuários: ' . $exception->getMessage());
            $this->error('Erro interno ao buscar usuários.', 500);
        }
    }

    public function update(Request $request, int $id): void
    {
        $actor = $this->currentUser();

        try {
            $result = (new UsuarioService())->updateProfile(
                $id,
                (int) $actor->sub,
                (string) $actor->role,
                $request->getBody()
            );
            $this->respond([
                'sucesso' => true,
                'mensagem' => $result['changed']
                    ? 'Usuário atualizado com sucesso.'
                    : 'Nenhuma alteração foi necessária.',
                'usuario' => $result['user'],
            ]);
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage(), 400);
        } catch (\OutOfBoundsException $exception) {
            $this->error($exception->getMessage(), 404);
        } catch (\DomainException $exception) {
            $status = (int) $exception->getCode();
            $this->error($exception->getMessage(), $status >= 400 && $status <= 599 ? $status : 409);
        } catch (\PDOException $exception) {
            if ($exception->getCode() == 23505 || str_contains($exception->getMessage(), 'uq_usuario_email')) {
                $this->error('Este e-mail já está sendo utilizado por outro usuário.', 409);
                return;
            }
            error_log('Erro de BD ao atualizar usuário: ' . $exception->getMessage());
            $this->error('Erro interno ao atualizar usuário.', 500);
        } catch (Exception $exception) {
            error_log('Erro ao atualizar usuário: ' . $exception->getMessage());
            $this->error('Erro interno ao processar a atualização.', 500);
        }
    }

    public function updatePassword(Request $request, int $id): void
    {
        $actor = $this->currentUser();

        try {
            (new UsuarioService())->updatePassword(
                $id,
                (int) $actor->sub,
                (string) $actor->role,
                $request->getBody()
            );
            $this->respond(['sucesso' => true, 'mensagem' => 'Senha atualizada com sucesso.']);
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage(), 400);
        } catch (\OutOfBoundsException $exception) {
            $this->error($exception->getMessage(), 404);
        } catch (\DomainException $exception) {
            $status = (int) $exception->getCode();
            $this->error($exception->getMessage(), $status >= 400 && $status <= 599 ? $status : 409);
        } catch (Exception $exception) {
            error_log('Erro no updatePassword: ' . $exception->getMessage());
            $this->error('Erro interno ao atualizar a senha.', 500);
        }
    }
}
