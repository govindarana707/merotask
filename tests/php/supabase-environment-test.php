<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Support/Environment.php';
require_once dirname(__DIR__, 2) . '/app/Support/Supabase.php';

use MeroTask\Support\Environment;
use MeroTask\Support\SupabaseConfig;
use MeroTask\Support\SupabaseException;
use MeroTask\Support\SupabaseHttpClient;
use MeroTask\Support\SupabaseTransport;

function environment_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function environment_failure(string $code, callable $operation): void
{
    try {
        $operation();
    } catch (SupabaseException $exception) {
        environment_assert($exception->errorCode === $code, 'Unexpected environment error.');
        return;
    }
    throw new RuntimeException('An unsafe environment configuration was accepted.');
}

$saved = [];
foreach (['MEROTASK_ENV', 'APP_ENV', 'SUPABASE_URL', 'SUPABASE_PUBLISHABLE_KEY'] as $name) {
    $saved[$name] = getenv($name);
}
$temporary = tempnam(sys_get_temp_dir(), 'merotask-env-');
try {
    $key = 'sb_publishable_' . str_repeat('e', 24);
    $hosted = 'https://esjbiigkmoumlgyuylcs.supabase.co';
    $local = 'http://127.0.0.1:59421';
    $configFile = dirname(__DIR__, 2) . '/config/supabase.php';
    foreach (['production', 'staging', ''] as $appEnvironment) {
        environment_failure('ENVIRONMENT_INVALID', static fn () => new SupabaseConfig($local, $key, 'local', $appEnvironment));
    }
    foreach (['http://localhost:59421', 'http://127.0.0.1:58421', 'http://127.0.0.2:59421', 'http://127.1:59421', 'http://127.0.0.1:59421@attacker.test', 'http://127.0.0.1:59421/path', 'http://127.0.0.1:59421?x=y', $hosted] as $url) {
        environment_failure('CONFIG_INVALID', static fn () => new SupabaseConfig($url, $key, 'local', 'development'));
    }
    environment_failure('CONFIG_INVALID', static fn () => new SupabaseConfig($local, $key, 'hosted', 'development'));
    environment_failure('ENVIRONMENT_INVALID', static fn () => new SupabaseConfig($hosted, $key, 'invalid'));

    $transport = new class implements SupabaseTransport {
        public array $calls = [];
        public function send(string $url, #[\SensitiveParameter] array $options): array
        {
            $this->calls[] = [$url, $options];
            return ['body' => '{}', 'status' => 200, 'errno' => 0, 'content_type' => 'application/json'];
        }
    };
    $client = new SupabaseHttpClient(new SupabaseConfig($local, $key, 'local', 'development'), $transport);
    $client->request('GET', '/auth/v1/settings');
    [$url, $options] = $transport->calls[0];
    environment_assert($url === $local . '/auth/v1/settings', 'Local origin changed.');
    environment_assert($options[CURLOPT_PROTOCOLS] === CURLPROTO_HTTP, 'Local protocol not explicit.');
    environment_assert(!$options[CURLOPT_FOLLOWLOCATION] && $options[CURLOPT_MAXREDIRS] === 0, 'Local redirects enabled.');
    environment_assert($options[CURLOPT_SSL_VERIFYPEER] && $options[CURLOPT_SSL_VERIFYHOST] === 2, 'TLS verification changed.');

    putenv('MEROTASK_ENV');
    putenv('APP_ENV=production');
    putenv('SUPABASE_URL=' . $hosted);
    putenv('SUPABASE_PUBLISHABLE_KEY=' . $key);
    $_GET['MEROTASK_ENV'] = 'local';
    $hostedClient = require $configFile;
    environment_assert($hostedClient instanceof SupabaseHttpClient, 'Hosted default failed.');
    putenv('MEROTASK_ENV=local');
    environment_failure('ENVIRONMENT_INVALID', static fn () => require $configFile);
    putenv('APP_ENV=development');
    environment_failure('CONFIG_INVALID', static fn () => require $configFile);
    putenv('SUPABASE_URL=' . $local);
    $localClient = require $configFile;
    environment_assert($localClient instanceof SupabaseHttpClient, 'Explicit local configuration failed.');
    environment_assert(getenv('SUPABASE_URL') === $local, 'Configuration loader mutated process values.');
    putenv('MEROTASK_ENV=hosted');
    environment_failure('CONFIG_INVALID', static fn () => require $configFile);
    putenv('SUPABASE_URL=https://unrelated.supabase.co');
    environment_failure('CONFIG_INVALID', static fn () => require $configFile);
    putenv('MEROTASK_ENV=../../unexpected');
    environment_failure('ENVIRONMENT_INVALID', static fn () => require $configFile);
    putenv('MEROTASK_ENV=local');
    putenv('SUPABASE_PUBLISHABLE_KEY=');
    environment_failure('CONFIG_MISSING', static fn () => require $configFile);

    file_put_contents($temporary, "# fixture\nAPP_ENV=development\nQUOTED=\"example value\"\nEMPTY=\n");
    $values = Environment::read($temporary);
    environment_assert($values === ['APP_ENV' => 'development', 'QUOTED' => 'example value', 'EMPTY' => ''], 'Environment parsing failed.');
    file_put_contents($temporary, "invalid fixture line\n");
    try {
        Environment::read($temporary);
        throw new LogicException('Malformed configuration accepted.');
    } catch (RuntimeException $exception) {
        environment_assert($exception->getMessage() === 'Invalid environment configuration entry.', 'Environment parser leaked input.');
    }
    echo "Supabase environment tests passed (selection, production guard, loopback isolation, hosted identity, no fallback).\n";
} finally {
    unset($_GET['MEROTASK_ENV']);
    foreach ($saved as $name => $value) {
        putenv($value === false ? $name : $name . '=' . $value);
    }
    unlink($temporary);
}
