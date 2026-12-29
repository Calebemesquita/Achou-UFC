<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$projectRoot = dirname(__DIR__);
require $projectRoot . '/vendor/autoload.php';

Dotenv::createImmutable($projectRoot)->safeLoad();

$applyChanges = in_array('--apply', $argv, true);
$host = $_ENV['DB_HOST'] ?? '127.0.0.1';
$port = $_ENV['DB_PORT'] ?? '5432';
$database = $_ENV['DB_NAME'] ?? '';
$username = $_ENV['DB_USER'] ?? '';
$password = $_ENV['DB_PASS'] ?? '';
$sslMode = $_ENV['DB_SSLMODE'] ?? 'require';

if ($database === '' || $username === '') {
    fwrite(STDERR, "DB_NAME and DB_USER must be configured in .env.\n");
    exit(1);
}

$pdo = new PDO(
    "pgsql:host={$host};port={$port};dbname={$database};sslmode={$sslMode}",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$textColumns = [
    'usuario' => ['nome'],
    'categoria' => ['nome'],
    'local' => ['nome_local', 'descricao'],
    'item_perdido' => ['titulo', 'descricao'],
];

if ($applyChanges) {
    $pdo->beginTransaction();
}

$changedRecords = 0;
try {
    foreach ($textColumns as $table => $columns) {
        $selectedColumns = implode(', ', array_map(static fn (string $column): string => '"' . $column . '"', $columns));
        $select = $pdo->query("SELECT id, {$selectedColumns} FROM \"{$table}\"");
        $updateValues = implode(', ', array_map(static fn (string $column): string => '"' . $column . '" = :' . $column, $columns));
        $update = $pdo->prepare("UPDATE \"{$table}\" SET {$updateValues} WHERE id = :id");

        while ($record = $select->fetch(PDO::FETCH_ASSOC)) {
            $values = ['id' => $record['id']];
            $changed = false;
            foreach ($columns as $column) {
                $value = $record[$column];
                $decoded = $value === null
                    ? null
                    : html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $values[$column] = $decoded;
                $changed = $changed || $decoded !== $value;
            }

            if (!$changed) {
                continue;
            }

            $changedRecords++;
            if ($applyChanges) {
                $update->execute($values);
            }
        }
    }

    if ($applyChanges) {
        $pdo->commit();
        fwrite(STDOUT, "Decoded HTML entities in {$changedRecords} records.\n");
    } else {
        fwrite(STDOUT, "Found {$changedRecords} records to update. Re-run with --apply to save changes.\n");
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Migration failed: {$exception->getMessage()}\n");
    exit(1);
}
