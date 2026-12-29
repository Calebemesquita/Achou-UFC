<?php

declare(strict_types=1);

use Core\Database;
use Models\Reivindicacao;
use PHPUnit\Framework\TestCase;

final class ReivindicacaoTest extends TestCase
{
    private PDO $database;
    private int $adminId;
    private int $studentId;
    private int $categoryId;
    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        if (($_ENV['APP_ENV'] ?? '') !== 'test' || ($_ENV['DB_NAME'] ?? '') !== 'achou_test') {
            throw new RuntimeException('ReivindicacaoTest requires APP_ENV=test and DB_NAME=achou_test.');
        }

        $this->database = Database::getConnection();
        $this->database->exec(
            'TRUNCATE TABLE rate_limit, token_autenticacao, reivindicacao, item_perdido, '
            . 'aluno, administracao, usuario, local, categoria RESTART IDENTITY CASCADE'
        );

        $this->categoryId = (int) $this->database
            ->query("INSERT INTO categoria (nome) VALUES ('Test category') RETURNING id")
            ->fetchColumn();
        $this->locationId = (int) $this->database
            ->query("INSERT INTO local (nome_local) VALUES ('Test location') RETURNING id")
            ->fetchColumn();

        $this->adminId = (int) $this->database->query(
            "INSERT INTO usuario (nome, email, senha, role, email_verificado_em) "
            . "VALUES ('Test admin', 'admin@ufc.br', 'test-hash', 'admin', NOW()) RETURNING id"
        )->fetchColumn();
        $this->studentId = (int) $this->database->query(
            "INSERT INTO usuario (nome, email, senha, role, email_verificado_em) "
            . "VALUES ('Test student', 'student@alu.ufc.br', 'test-hash', 'aluno', NOW()) RETURNING id"
        )->fetchColumn();

        $student = $this->database->prepare(
            'INSERT INTO aluno (aluno_id, matricula) VALUES (:student_id, :student_number)'
        );
        $student->execute(['student_id' => $this->studentId, 'student_number' => '399800001']);
    }

    public function test_rejects_claims_for_unavailable_items(): void
    {
        $itemId = $this->createItem('devolvido');

        $this->expectException(InvalidArgumentException::class);
        (new Reivindicacao())->registrarPedido($itemId, $this->studentId);
    }

    public function test_respects_the_pending_claim_limit(): void
    {
        $nextItemId = 0;
        for ($index = 0; $index < 4; $index++) {
            $itemId = $this->createItem($index < 3 ? 'em_analise' : 'disponivel');
            if ($index < 3) {
                $this->createClaim($itemId);
            } else {
                $nextItemId = $itemId;
            }
        }

        self::assertGreaterThan(0, $nextItemId);
        $this->expectException(DomainException::class);
        (new Reivindicacao())->registrarPedido($nextItemId, $this->studentId);
    }

    public function test_approval_marks_the_item_as_returned(): void
    {
        $itemId = $this->createItem('em_analise');
        $claimId = $this->createClaim($itemId);

        (new Reivindicacao())->processarAvaliacao($claimId, 'aprovado', $itemId, 'devolvido');

        self::assertSame('devolvido', $this->itemStatus($itemId));
        self::assertSame('aprovado', $this->claimStatus($claimId));
    }

    public function test_rejection_makes_the_item_available_again(): void
    {
        $itemId = $this->createItem('em_analise');
        $claimId = $this->createClaim($itemId);

        (new Reivindicacao())->processarAvaliacao($claimId, 'recusado', $itemId, 'disponivel');

        self::assertSame('disponivel', $this->itemStatus($itemId));
        self::assertSame('recusado', $this->claimStatus($claimId));
    }

    private function createItem(string $status): int
    {
        $item = $this->database->prepare(
            'INSERT INTO item_perdido '
            . '(titulo, descricao, local_id, categoria_id, registrado_por, status) '
            . 'VALUES (:title, :description, :location_id, :category_id, :admin_id, :status) RETURNING id'
        );
        $item->execute([
            'title' => 'Test item ' . bin2hex(random_bytes(4)),
            'description' => 'Test description',
            'location_id' => $this->locationId,
            'category_id' => $this->categoryId,
            'admin_id' => $this->adminId,
            'status' => $status,
        ]);

        return (int) $item->fetchColumn();
    }

    private function createClaim(int $itemId): int
    {
        $claim = $this->database->prepare(
            "INSERT INTO reivindicacao (status_reivindicacao, item_id, aluno_id) "
            . "VALUES ('pendente', :item_id, :student_id) RETURNING id"
        );
        $claim->execute(['item_id' => $itemId, 'student_id' => $this->studentId]);

        return (int) $claim->fetchColumn();
    }

    private function itemStatus(int $itemId): string
    {
        $query = $this->database->prepare('SELECT status FROM item_perdido WHERE id = :id');
        $query->execute(['id' => $itemId]);

        return (string) $query->fetchColumn();
    }

    private function claimStatus(int $claimId): string
    {
        $query = $this->database->prepare(
            'SELECT status_reivindicacao FROM reivindicacao WHERE id = :id'
        );
        $query->execute(['id' => $claimId]);

        return (string) $query->fetchColumn();
    }
}
