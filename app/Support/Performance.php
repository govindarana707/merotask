<?php
declare(strict_types=1);

namespace MeroTask\Support;

/** Development-only timings: fixed labels and durations, never request data or credentials. */
final class Performance
{
    private static bool $enabled = false;
    private static array $metrics = [];

    public static function start(): void
    {
        require_once __DIR__ . '/Environment.php';
        $mode = getenv('MEROTASK_ENV') === 'local' ? 'local' : 'hosted';
        $values = Environment::read(dirname(__DIR__, 2) . ($mode === 'local' ? '/.env.local' : '/.env'));
        $setting = static fn(string $key): string => getenv($key) === false ? ($values[$key] ?? '') : (string) getenv($key);
        self::$enabled = $setting('APP_ENV') === 'development' && $setting('APP_TIMINGS') === '1'
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
        if (!self::$enabled) return;
        $started = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
        ob_start(static function (string $output) use ($started): string {
            self::record('php', (microtime(true) - $started) * 1000);
            if (!headers_sent()) header('Server-Timing: ' . implode(', ', self::$metrics));
            return $output;
        });
    }

    public static function record(string $name, float $milliseconds, string $description = ''): void
    {
        if (!self::$enabled) return;
        self::$metrics[] = $name . ';dur=' . number_format($milliseconds, 2, '.', '')
            . ($description === '' ? '' : ';desc="' . $description . '"');
    }
}
