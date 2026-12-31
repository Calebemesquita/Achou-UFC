<?php

namespace Models;

use Models\BaseModel;
use PDO;

class Reivindicacao extends BaseModel
{
    protected string $table = 'reivindicacao';

    public function create(
        string $status_reivindicacao,
        string $data_solicitacao,
        int    $item_id,
        int    $aluno_id
    ): int {
        $sql = "INSERT INTO {$this->table}
                    (status_reivindicacao, data_solicitacao, item_id, aluno_id)
                VALUES
                    (:status_reivindicacao, :data_solicitacao, :item_id, :aluno_id)
                RETURNING id";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'status_reivindicacao' => $status_reivindicacao,
            'data_solicitacao'     => $data_solicitacao,
            'item_id'              => $item_id,
            'aluno_id'             => $aluno_id,
        ]);

        return (int) $stmt->fetchColumn();
    }

    private function buildWhereClause(array $filtros): array
    {
        $where = [];
        $binds = [];

        if (!empty($filtros['status_reivindicacao'])) {
            $where[]                        = "r.status_reivindicacao = :status_reivindicacao";
            $binds[':status_reivindicacao'] = $filtros['status_reivindicacao'];
        }

        if (!empty($filtros['aluno_id'])) {
            $where[]            = "r.aluno_id = :aluno_id";
            $binds[':aluno_id'] = (int) $filtros['aluno_id'];
        }

        $sqlWhere = count($where) > 0 ? ' WHERE ' . implode(' AND ', $where) : '';

        return ['sql' => $sqlWhere, 'binds' => $binds];
    }

    public function countFiltered(array $filtros = []): int
    {
        $whereData = $this->buildWhereClause($filtros);
        $sql       = "SELECT COUNT(r.id) FROM {$this->table} r" . $whereData['sql'];
        $stmt      = $this->db->prepare($sql);
        $stmt->execute($whereData['binds']);
        return (int) $stmt->fetchColumn();
    }

    public function findAllWithDetails(int $limit = 20, int $offset = 0, array $filtros = []): array
    {
        $whereData = $this->buildWhereClause($filtros);

        $sql = "SELECT r.id,
                       r.item_id,
                       r.status_reivindicacao,
                       r.data_solicitacao,
                       i.titulo     AS item_titulo,
                       c.nome        AS categoria,
                       l.nome_local  AS local,
                       u.nome       AS aluno_nome,
                       u.email      AS aluno_email,
                       a.matricula
                FROM {$this->table} r
                INNER JOIN item_perdido i ON r.item_id   = i.id
                LEFT JOIN categoria c     ON i.categoria_id = c.id
                LEFT JOIN local l         ON i.local_id = l.id
                INNER JOIN aluno        a ON r.aluno_id  = a.aluno_id
                INNER JOIN usuario      u ON a.aluno_id  = u.id"
            . $whereData['sql']
            . " ORDER BY r.data_solicitacao DESC
               LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);

        foreach ($whereData['binds'] as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function lockStudent(int $studentId): bool
    {
        $statement = $this->db->prepare(
            'SELECT aluno_id FROM aluno WHERE aluno_id = :student_id FOR UPDATE'
        );
        $statement->execute(['student_id' => $studentId]);

        return $statement->fetchColumn() !== false;
    }

    public function hasPendingForStudentAndItem(int $itemId, int $studentId): bool
    {
        $statement = $this->db->prepare(
            "SELECT 1 FROM {$this->table}
             WHERE item_id = :item_id AND aluno_id = :student_id
               AND status_reivindicacao = 'pendente'
             LIMIT 1"
        );
        $statement->execute(['item_id' => $itemId, 'student_id' => $studentId]);

        return $statement->fetchColumn() !== false;
    }

    public function countPendingForStudent(int $studentId): int
    {
        $statement = $this->db->prepare(
            "SELECT COUNT(*) FROM {$this->table}
             WHERE aluno_id = :student_id AND status_reivindicacao = 'pendente'"
        );
        $statement->execute(['student_id' => $studentId]);

        return (int) $statement->fetchColumn();
    }

    public function findItemStatusForUpdate(int $itemId): string|false
    {
        $statement = $this->db->prepare(
            'SELECT status FROM item_perdido WHERE id = :item_id FOR UPDATE'
        );
        $statement->execute(['item_id' => $itemId]);

        return $statement->fetchColumn();
    }

    public function hasPendingForItem(int $itemId): bool
    {
        $statement = $this->db->prepare(
            "SELECT 1 FROM {$this->table}
             WHERE item_id = :item_id AND status_reivindicacao = 'pendente'
             LIMIT 1"
        );
        $statement->execute(['item_id' => $itemId]);

        return $statement->fetchColumn() !== false;
    }

    public function createPending(int $itemId, int $studentId): int
    {
        $statement = $this->db->prepare(
            "INSERT INTO {$this->table} (status_reivindicacao, item_id, aluno_id)
             VALUES ('pendente', :item_id, :student_id) RETURNING id"
        );
        $statement->execute(['item_id' => $itemId, 'student_id' => $studentId]);

        return (int) $statement->fetchColumn();
    }

    public function updateItemStatus(int $itemId, string $status): void
    {
        $statement = $this->db->prepare('UPDATE item_perdido SET status = :status WHERE id = :id');
        $statement->execute(['status' => $status, 'id' => $itemId]);
    }

    public function lockForReview(int $claimId): ?array
    {
        $statement = $this->db->prepare(
            "SELECT id, item_id, aluno_id, status_reivindicacao
             FROM {$this->table} WHERE id = :id FOR UPDATE"
        );
        $statement->execute(['id' => $claimId]);
        $claim = $statement->fetch(PDO::FETCH_ASSOC);

        return $claim !== false ? $claim : null;
    }

    public function updateClaimStatus(int $claimId, string $status): void
    {
        $statement = $this->db->prepare(
            "UPDATE {$this->table} SET status_reivindicacao = :status WHERE id = :id"
        );
        $statement->execute(['status' => $status, 'id' => $claimId]);
    }

    public function rejectOtherPendingForItem(int $itemId, int $exceptClaimId): void
    {
        $statement = $this->db->prepare(
            "UPDATE {$this->table}
             SET status_reivindicacao = 'recusado'
             WHERE item_id = :item_id AND id != :claim_id
               AND status_reivindicacao = 'pendente'"
        );
        $statement->execute(['item_id' => $itemId, 'claim_id' => $exceptClaimId]);
    }
}
