<?php

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'bootstrap.php';

$requiredVariables = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USERNAME', 'DB_PASSWORD'];
$configuration = [];

foreach ($requiredVariables as $variable) {
    $value = getenv($variable);

    if ($value === false) {
        throw new RuntimeException('Missing required database setting: ' . $variable);
    }

    $configuration[$variable] = $value;
}

if (!ctype_digit($configuration['DB_PORT']) || (int) $configuration['DB_PORT'] < 1 || (int) $configuration['DB_PORT'] > 65535) {
    throw new RuntimeException('DB_PORT must be a valid TCP port.');
}

$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
    $configuration['DB_HOST'],
    (int) $configuration['DB_PORT'],
    $configuration['DB_NAME']
);

$pdo = new PDO($dsn, $configuration['DB_USERNAME'], $configuration['DB_PASSWORD'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

$pdo->exec("SET time_zone = '+00:00'");

return $pdo;
