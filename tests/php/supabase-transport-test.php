<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Support/Supabase.php';

use MeroTask\Support\SupabaseConfig;
use MeroTask\Support\SupabaseException;
use MeroTask\Support\SupabaseHttpClient;
use MeroTask\Support\SupabaseTransport;

function check_supabase(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expect_supabase(string $code, callable $operation, ?int $status = null): void
{
    try {
        $operation();
    } catch (SupabaseException $exception) {
        check_supabase($exception->errorCode === $code, 'Unexpected error code.');
        check_supabase($exception->httpStatus === $status, 'Unexpected HTTP status.');
        check_supabase(!str_contains(json_encode($exception->details()), 'sensitive-marker'), 'Error exposed upstream content.');
        check_supabase($exception->getPrevious() === null, 'Error retained an unsafe exception chain.');
        return;
    }
    throw new RuntimeException('Expected failure: ' . $code);
}

final class FakeSupabaseTransport implements SupabaseTransport
{
    public array $requests = [];
    public array $result = ['status' => 200, 'body' => '{"ok":true}', 'errno' => 0, 'content_type' => 'application/json; charset=utf-8'];
    public bool $throw = false;

    public function send(string $url, #[\SensitiveParameter] array $options): array
    {
        $this->requests[] = [$url, $options];
        if ($this->throw) {
            throw new RuntimeException('sensitive-marker');
        }
        return $this->result;
    }
}

$log = tempnam(sys_get_temp_dir(), 'merotask-supabase-');
$oldLog = ini_get('error_log');
$oldMode = getenv('MEROTASK_ENV');
$oldAppEnvironment = getenv('APP_ENV');
ini_set('error_log', $log);
try {
    putenv('MEROTASK_ENV=hosted');
    putenv('APP_ENV=production');
    $key = 'sb_publishable_' . str_repeat('x', 24); // Fictional test credential.
    $origin = 'https://example.supabase.co';
    expect_supabase('CONFIG_MISSING', static fn () => new SupabaseConfig('', $key));
    expect_supabase('CONFIG_MISSING', static fn () => new SupabaseConfig($origin, ''));
    $oldUrl = getenv('SUPABASE_URL');
    $oldKey = getenv('SUPABASE_PUBLISHABLE_KEY');
    try {
        putenv('SUPABASE_URL');
        putenv('SUPABASE_PUBLISHABLE_KEY');
        expect_supabase('CONFIG_MISSING', static fn () => SupabaseConfig::fromEnvironment());
        putenv('SUPABASE_URL=' . $origin);
        putenv('SUPABASE_PUBLISHABLE_KEY=' . $key);
        check_supabase(SupabaseConfig::fromEnvironment()->origin === $origin, 'Environment loading failed.');
    } finally {
        putenv($oldUrl === false ? 'SUPABASE_URL' : 'SUPABASE_URL=' . $oldUrl);
        putenv($oldKey === false ? 'SUPABASE_PUBLISHABLE_KEY' : 'SUPABASE_PUBLISHABLE_KEY=' . $oldKey);
    }
    foreach (['http://example.supabase.co', $origin . ':443', $origin . '/rest/v1', $origin . '?key=x', $origin . '#x', 'https://user:password@example.supabase.co', $origin . "\r\nHost: attacker.test"] as $url) {
        expect_supabase('CONFIG_INVALID', static fn () => new SupabaseConfig($url, $key));
    }
    foreach (['sb_secret_sensitive-marker', 'eyJ.legacy.jwt', 'your-publishable-key', $key . "\r\nX: injected"] as $invalidKey) {
        expect_supabase('CONFIG_INVALID', static fn () => new SupabaseConfig($origin, $invalidKey));
    }
    $config = new SupabaseConfig($origin . '/', $key);
    $transport = new FakeSupabaseTransport();
    $client = new SupabaseHttpClient($config, $transport);
    $response = $client->request('GET', '/rest/v1/', query: ['select' => '*', 'title' => 'eq.a b&c']);
    check_supabase($response->status === 200 && $response->data === ['ok' => true], 'JSON response failed.');
    [$url, $options] = $transport->requests[0];
    check_supabase($url === $origin . '/rest/v1/?select=%2A&title=eq.a%20b%26c', 'Query encoding/origin failed.');
    check_supabase($options[CURLOPT_SSL_VERIFYPEER] && $options[CURLOPT_SSL_VERIFYHOST] === 2, 'TLS verification disabled.');
    check_supabase(!$options[CURLOPT_FOLLOWLOCATION] && $options[CURLOPT_MAXREDIRS] === 0, 'Redirects enabled.');
    check_supabase($options[CURLOPT_PROTOCOLS] === CURLPROTO_HTTPS && $options[CURLOPT_REDIR_PROTOCOLS] === CURLPROTO_HTTPS, 'Protocol restriction missing.');
    check_supabase($options[CURLOPT_TIMEOUT_MS] === 15000 && $options[CURLOPT_CONNECTTIMEOUT_MS] === 5000, 'Timeouts missing.');
    check_supabase($options[CURLOPT_HTTPHEADER] === ['Accept: application/json', 'apikey: ' . $key], 'Publishable headers incorrect.');
    $client->request('POST', '/rest/v1/tasks', ['title' => 'Test'], 'header.payload.signature');
    $options = $transport->requests[1][1];
    check_supabase($options[CURLOPT_POSTFIELDS] === '{"title":"Test"}', 'JSON request failed.');
    check_supabase(in_array('Authorization: Bearer header.payload.signature', $options[CURLOPT_HTTPHEADER], true), 'User token missing.');
    $client->request('GET', '/auth/v1/settings');
    check_supabase(!in_array('Authorization: Bearer header.payload.signature', $transport->requests[2][1][CURLOPT_HTTPHEADER], true), 'User token leaked to later request.');
    foreach (['https://attacker.test/', '//attacker.test/', '/%2f%2fattacker.test', '/rest/../auth', '/rest\\attacker', '/rest?apikey=x', "/rest\r\nX: injected"] as $path) {
        expect_supabase('REQUEST_INVALID', static fn () => $client->request('GET', $path));
    }
    check_supabase(count($transport->requests) === 3, 'Invalid paths reached transport.');
    expect_supabase('REQUEST_INVALID', static fn () => $client->request('TRACE', '/'));
    expect_supabase('REQUEST_INVALID', static fn () => $client->request('GET', '/', ['bad' => true]));
    expect_supabase('REQUEST_INVALID', static fn () => $client->request('POST', '/', [NAN]));
    expect_supabase('REQUEST_INVALID', static fn () => $client->request('GET', '/', accessToken: "bad\r\nheader"));
    foreach ([301, 302, 307, 308, 400, 401, 403, 429, 500, 503] as $status) {
        $transport->result['status'] = $status;
        $transport->result['body'] = '{"message":"sensitive-marker"}';
        expect_supabase($status < 400 ? 'REDIRECT_BLOCKED' : 'HTTP_ERROR', static fn () => $client->request('GET', '/'), $status);
    }
    $transport->result['status'] = 200;
    foreach (['', '<html>sensitive-marker</html>', '{broken'] as $body) {
        $transport->result['body'] = $body;
        expect_supabase('INVALID_RESPONSE', static fn () => $client->request('GET', '/'), 200);
    }
    $transport->result['body'] = '{}';
    $transport->result['content_type'] = 'text/html';
    expect_supabase('INVALID_RESPONSE', static fn () => $client->request('GET', '/'), 200);
    $transport->result['content_type'] = 'application/problem+json';
    check_supabase($client->request('GET', '/')->data === [], 'JSON suffix rejected.');
    foreach ([204, 205] as $status) {
        $transport->result['status'] = $status;
        $transport->result['body'] = '';
        check_supabase($client->request('DELETE', '/')->data === null, 'Empty success rejected.');
    }
    $transport->result['status'] = 200;
    check_supabase($client->request('HEAD', '/')->data === null, 'HEAD response rejected.');
    $transport->result['errno'] = CURLE_OPERATION_TIMEDOUT;
    expect_supabase('TIMEOUT', static fn () => $client->request('GET', '/'));
    $transport->result['errno'] = CURLE_SSL_CONNECT_ERROR;
    expect_supabase('NETWORK_ERROR', static fn () => $client->request('GET', '/'));
    $transport->result['errno'] = 0;
    $transport->result['status'] = 0;
    expect_supabase('NETWORK_ERROR', static fn () => $client->request('GET', '/'));
    $transport->throw = true;
    expect_supabase('NETWORK_ERROR', static fn () => $client->request('GET', '/'));
    ob_start();
    var_dump($config, $client);
    $debug = ob_get_clean();
    $logs = file_get_contents($log);
    foreach ([$key, 'header.payload.signature', 'sensitive-marker', $origin] as $secret) {
        check_supabase(!str_contains($logs, $secret), 'Logs contain sensitive data.');
    }
    check_supabase(!str_contains($debug, $key), 'Debug output exposed a key.');
    echo "Supabase transport tests passed (configuration, origin, TLS, JSON, status, redirects, timeout, network, redaction).\n";
} finally {
    putenv($oldMode === false ? 'MEROTASK_ENV' : 'MEROTASK_ENV=' . $oldMode);
    putenv($oldAppEnvironment === false ? 'APP_ENV' : 'APP_ENV=' . $oldAppEnvironment);
    ini_set('error_log', $oldLog);
    unlink($log);
}
