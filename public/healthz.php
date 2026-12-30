<?php

declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');

foreach (['curl', 'fileinfo', 'mbstring', 'pdo_pgsql'] as $extension) {
    if (!extension_loaded($extension)) {
        http_response_code(503);
        exit("unavailable\n");
    }
}

$projectRoot = dirname(__DIR__);
$environmentLoader = $projectRoot . '/src/Core/Environment.php';
if (is_file($projectRoot . '/.env') && is_file($environmentLoader)) {
    require_once $environmentLoader;
    Core\Environment::load($projectRoot);
}

require_once $projectRoot . '/vendor/autoload.php';

$jwtSecret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET');
if (!is_string($jwtSecret) || strlen($jwtSecret) < 32) {
    http_response_code(503);
    exit("unavailable\n");
}

$photoDirectory = $_ENV['ITEM_PHOTO_DIRECTORY'] ?? getenv('ITEM_PHOTO_DIRECTORY');
if (!is_string($photoDirectory) || !is_dir($photoDirectory) || !is_writable($photoDirectory)) {
    http_response_code(503);
    exit("unavailable\n");
}

Core\Database::getConnection()->query('SELECT 1');

echo "ok\n";
