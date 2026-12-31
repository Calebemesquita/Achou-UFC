<?php

declare(strict_types=1);

namespace Services;

use Core\Database;
use DomainException;
use InvalidArgumentException;
use LogicException;
use Models\Reivindicacao;
use OutOfBoundsException;
use PDO;
use Throwable;

final class ReivindicacaoService
{
    private const MAX_PENDING_PER_STUDENT = 3;

    private PDO $database;
    private Reivindicacao $claims;

    public function __construct(?Reivindicacao $claims = null)
    {
        $this->database = Database::getConnection();
        $this->claims = $claims ?? new Reivindicacao();
    }

    public function submit(int $itemId, int $studentId): int
    {
        return $this->withinTransaction(function () use ($itemId, $studentId): int {
            if (!$this->claims->lockStudent($studentId)) {
                throw new InvalidArgumentException('Aluno não encontrado.');
            }

            if ($this->claims->hasPendingForStudentAndItem($itemId, $studentId)) {
                throw new DomainException('Você já enviou uma reivindicação pendente para este item.');
            }

            if ($this->claims->countPendingForStudent($studentId) >= self::MAX_PENDING_PER_STUDENT) {
                throw new DomainException(
                    'Você já possui 3 reivindicações pendentes. Aguarde a avaliação de uma delas antes de enviar outra.'
                );
            }

            $itemStatus = $this->claims->findItemStatusForUpdate($itemId);
            if ($itemStatus === false) {
                throw new InvalidArgumentException('Item não encontrado.');
            }

            $normalizedStatus = str_replace('í', 'i', strtolower(trim($itemStatus)));
            if ($normalizedStatus !== 'disponivel') {
                throw new InvalidArgumentException(
                    'Este item não está mais disponível para reivindicação (status atual: ' . $itemStatus . ').'
                );
            }

            if ($this->claims->hasPendingForItem($itemId)) {
                throw new InvalidArgumentException('Este item já está em análise por outra reivindicação.');
            }

            $claimId = $this->claims->createPending($itemId, $studentId);
            $this->claims->updateItemStatus($itemId, 'em_analise');

            return $claimId;
        });
    }

    /** @return array{total: int, data: array} */
    public function listClaims(int $limit, int $offset, array $filters): array
    {
        return [
            'total' => $this->claims->countFiltered($filters),
            'data' => $this->claims->findAllWithDetails($limit, $offset, $filters),
        ];
    }

    public function listForStudent(int $studentId, int $limit = 100): array
    {
        return $this->claims->findAllWithDetails($limit, 0, ['aluno_id' => $studentId]);
    }

    /** @return array{id: int, item_id: int, aluno_id: int, status_reivindicacao: string} */
    public function review(int $claimId, string $newStatus): array
    {
        if (!in_array($newStatus, ['aprovado', 'recusado'], true)) {
            throw new InvalidArgumentException("Status de reivindicação inválido: {$newStatus}.");
        }

        return $this->withinTransaction(function () use ($claimId, $newStatus): array {
            $claim = $this->claims->lockForReview($claimId);
            if ($claim === null) {
                throw new OutOfBoundsException('Reivindicação não encontrada.');
            }

            if ($claim['status_reivindicacao'] !== 'pendente') {
                throw new LogicException(
                    sprintf(
                        'Esta reivindicação não pode ser processada pois já está com status "%s".',
                        $claim['status_reivindicacao']
                    )
                );
            }

            $itemStatus = $newStatus === 'aprovado' ? 'devolvido' : 'disponivel';
            $this->claims->updateClaimStatus($claimId, $newStatus);
            if ($newStatus === 'aprovado') {
                $this->claims->rejectOtherPendingForItem((int) $claim['item_id'], $claimId);
            }
            $this->claims->updateItemStatus((int) $claim['item_id'], $itemStatus);

            return $claim;
        });
    }

    private function withinTransaction(callable $operation): mixed
    {
        $this->database->beginTransaction();

        try {
            $result = $operation();
            $this->database->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }
}
