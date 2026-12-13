<?php

declare(strict_types=1);

date_default_timezone_set('UTC');
require_once dirname(__DIR__) . '/app/Support/Environment.php';
require_once dirname(__DIR__) . '/app/Support/Supabase.php';

return (static function (): \MeroTask\Support\SupabaseHttpClient {
    $mode = getenv('MEROTASK_ENV') === false ? 'hosted' : getenv('MEROTASK_ENV');
    if (!in_array($mode, ['hosted', 'local'], true)) {
        throw new \MeroTask\Support\SupabaseException('ENVIRONMENT_INVALID');
    }
    $values = \MeroTask\Support\Environment::read(dirname(__DIR__) . ($mode === 'local' ? '/.env.local' : '/.env'));
    $setting = static fn (string $name, string $default = ''): string =>
        getenv($name) === false ? ($values[$name] ?? $default) : (string) getenv($name);
    $config = new \MeroTask\Support\SupabaseConfig(
        $setting('SUPABASE_URL'),
        $setting('SUPABASE_PUBLISHABLE_KEY'),
        $mode,
        $setting('APP_ENV', 'production')
    );
    if ($mode === 'hosted' && $config->origin !== 'https://esjbiigkmoumlgyuylcs.supabase.co') {
        throw new \MeroTask\Support\SupabaseException('CONFIG_INVALID');
    }
    return new \MeroTask\Support\SupabaseHttpClient($config);
})();
