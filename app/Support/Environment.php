<?php

declare(strict_types=1);

namespace MeroTask\Support;

use RuntimeException;

final class Environment
{
    /** Read configuration without changing the process environment. */
    public static function read(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read environment configuration.');
        }
        $values = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)=(.*)$/', $line, $matches)) {
                throw new RuntimeException('Invalid environment configuration entry.');
            }
            $value = trim($matches[2]);
            $quote = $value[0] ?? '';
            if (($quote === '"' || $quote === "'") && substr($value, -1) === $quote) {
                $value = substr($value, 1, -1);
            }
            $values[$matches[1]] = $value;
        }
        return $values;
    }
}
