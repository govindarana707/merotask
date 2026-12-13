<?php

declare(strict_types=1);

date_default_timezone_set('UTC');

$envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';

if (is_file($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES);

    if ($lines === false) {
        throw new RuntimeException('Unable to read the .env file.');
    }

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)=(.*)$/', $line, $matches)) {
            throw new RuntimeException('Invalid .env entry.');
        }

        $name = $matches[1];

        if (getenv($name) !== false) {
            continue;
        }

        $value = trim($matches[2]);
        $quote = $value[0] ?? '';

        if (($quote === '"' || $quote === "'") && substr($value, -1) === $quote) {
            $value = substr($value, 1, -1);
        }

        putenv($name . '=' . $value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}
