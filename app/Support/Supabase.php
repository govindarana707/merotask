<?php

declare(strict_types=1);

namespace MeroTask\Support;

use JsonException;
use RuntimeException;

require_once __DIR__ . '/Performance.php';

final class SupabaseException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly ?int $httpStatus = null)
    {
        parent::__construct(match ($errorCode) {
            'CONFIG_MISSING' => 'SUPABASE_URL and SUPABASE_PUBLISHABLE_KEY are required.',
            'CONFIG_INVALID' => 'Supabase requires a valid origin for the selected environment and a publishable key.',
            'ENVIRONMENT_INVALID' => 'Select hosted, or select local with APP_ENV=development.',
            'CURL_UNAVAILABLE' => 'The PHP cURL extension is required.',
            'REQUEST_INVALID' => 'The Supabase request method, path, token or JSON body is invalid.',
            'TIMEOUT' => 'The Supabase request timed out.',
            'NETWORK_ERROR' => 'The Supabase connection failed.',
            'REDIRECT_BLOCKED' => 'Supabase redirects are not permitted.',
            'HTTP_ERROR' => 'Supabase rejected the request.',
            'INVALID_RESPONSE' => 'Supabase returned an invalid JSON response.',
            default => 'The Supabase request failed.',
        });
    }

    public function details(): array
    {
        return ['code' => $this->errorCode, 'message' => $this->getMessage(), 'http_status' => $this->httpStatus];
    }
}

final class SupabaseConfig
{
    public readonly string $origin;

    public function __construct(
        #[\SensitiveParameter] string $url,
        #[\SensitiveParameter] private readonly string $publishableKey,
        public readonly string $environment = 'hosted',
        string $appEnvironment = 'production'
    )
    {
        if (!in_array($environment, ['hosted', 'local'], true)
            || ($environment === 'local' && $appEnvironment !== 'development')) {
            throw new SupabaseException('ENVIRONMENT_INVALID');
        }
        if ($url === '' || $publishableKey === '') {
            throw new SupabaseException('CONFIG_MISSING');
        }

        // Hosted: HTTPS origin only. Development: literal MeroTask loopback endpoint only.
        $validOrigin = $environment === 'local'
            ? in_array($url, ['http://127.0.0.1:59421', 'http://127.0.0.1:59421/'], true)
            : preg_match('~\Ahttps://[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?/?\z~D', $url)
                && filter_var($url, FILTER_VALIDATE_URL) !== false;
        if (!$validOrigin
            || !preg_match('/\Asb_publishable_[A-Za-z0-9_-]{20,200}\z/D', $publishableKey)) {
            throw new SupabaseException('CONFIG_INVALID');
        }

        $this->origin = rtrim($url, '/');
    }

    public static function fromEnvironment(): self
    {
        return new self(
            (string) getenv('SUPABASE_URL'),
            (string) getenv('SUPABASE_PUBLISHABLE_KEY'),
            getenv('MEROTASK_ENV') === false ? 'hosted' : (string) getenv('MEROTASK_ENV'),
            getenv('APP_ENV') === false ? 'production' : (string) getenv('APP_ENV')
        );
    }

    public function headers(#[\SensitiveParameter] ?string $accessToken): array
    {
        $headers = ['Accept: application/json', 'apikey: ' . $this->publishableKey];
        if ($accessToken !== null) {
            if (!preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/D', $accessToken)) {
                throw new SupabaseException('REQUEST_INVALID');
            }
            $headers[] = 'Authorization: Bearer ' . $accessToken;
        }
        return $headers;
    }

    public function __debugInfo(): array
    {
        return ['origin' => $this->origin, 'publishableKey' => '[redacted]'];
    }
}

interface SupabaseTransport
{
    /** Trusted transport boundary. Never supply an implementation from request input. */
    public function send(string $url, #[\SensitiveParameter] array $options): array;
}

final class SupabaseCurlTransport implements SupabaseTransport
{
    /** Keep a small per-request set of handles so libcurl can reuse HTTP keep-alive connections. */
    private array $handles = [];

    public function send(string $url, #[\SensitiveParameter] array $options): array
    {
        $method = (string) ($options[CURLOPT_CUSTOMREQUEST] ?? 'GET');
        $bodyMode = array_key_exists(CURLOPT_POSTFIELDS, $options) ? 'body' : 'empty';
        $key = $method . ':' . $bodyMode;
        if (!isset($this->handles[$key])) {
            $handle = curl_init();
            if ($handle === false) {
                throw new RuntimeException('Unable to create a Supabase HTTP handle.');
            }
            $this->handles[$key] = $handle;
        }

        $handle = $this->handles[$key];
        $options[CURLOPT_URL] = $url;
        $options[CURLOPT_NOBODY] = $method === 'HEAD';
        if (!curl_setopt_array($handle, $options)) {
            throw new RuntimeException('Unable to configure a Supabase HTTP request.');
        }
        $body = curl_exec($handle);
        $nameLookup = (float) curl_getinfo($handle, CURLINFO_NAMELOOKUP_TIME);
        $connect = (float) curl_getinfo($handle, CURLINFO_CONNECT_TIME);
        $appConnect = (float) curl_getinfo($handle, CURLINFO_APPCONNECT_TIME);
        $startTransfer = (float) curl_getinfo($handle, CURLINFO_STARTTRANSFER_TIME);
        $total = (float) curl_getinfo($handle, CURLINFO_TOTAL_TIME);
        $newConnections = (int) curl_getinfo($handle, CURLINFO_NUM_CONNECTS);
        Performance::record('dns', $nameLookup * 1000);
        Performance::record('tcp', max(0, $connect - $nameLookup) * 1000);
        Performance::record('tls', max(0, $appConnect - $connect) * 1000);
        Performance::record('upstream-ttfb', max(0, $startTransfer - $appConnect) * 1000);
        Performance::record('upstream-transfer', max(0, $total - $startTransfer) * 1000);
        Performance::record('curl-session', 0, $newConnections === 0 ? 'reused' : 'new connection');
        return [
            'body' => $body,
            'status' => (int) curl_getinfo($handle, CURLINFO_HTTP_CODE),
            'content_type' => (string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE),
            'errno' => curl_errno($handle),
            'new_connections' => $newConnections,
        ];
    }
}

final class SupabaseResponse
{
    public function __construct(public readonly int $status, public readonly mixed $data)
    {
    }
}

final class SupabaseHttpClient
{
    private readonly SupabaseTransport $transport;

    public function origin(): string { return $this->config->origin; }

    public function __construct(private readonly SupabaseConfig $config, ?SupabaseTransport $transport = null)
    {
        if (!extension_loaded('curl')) {
            throw new SupabaseException('CURL_UNAVAILABLE');
        }
        $this->transport = $transport ?? new SupabaseCurlTransport();
    }

    public function request(
        string $method,
        string $path,
        #[\SensitiveParameter] mixed $body = null,
        #[\SensitiveParameter] ?string $accessToken = null,
        array $query = []
    ): SupabaseResponse {
        $started = hrtime(true);
        try {
            return $this->perform($method, $path, $body, $accessToken, $query);
        } catch (SupabaseException $exception) {
            // Only locally defined codes and numeric status; never upstream text, URL, headers or bodies.
            error_log(sprintf('MeroTask Supabase: %s (HTTP %d).', $exception->errorCode, $exception->httpStatus ?? 0));
            throw $exception;
        } finally {
            // Only the validated literal API path; query values, headers and bodies are excluded.
            $label = preg_match('~\A/(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]*\z~D', $path) ? $path : 'invalid';
            Performance::record('supabase', (hrtime(true) - $started) / 1e6, $label);
        }
    }

    private function perform(
        string $method,
        string $path,
        #[\SensitiveParameter] mixed $body,
        #[\SensitiveParameter] ?string $accessToken,
        array $query
    ): SupabaseResponse {
        $method = strtoupper($method);
        // Only literal API paths. Query encoding is separate; URL authority cannot be replaced.
        if (!in_array($method, ['GET', 'POST', 'PATCH', 'PUT', 'DELETE', 'HEAD'], true)
            || !preg_match('~\A/(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]*\z~D', $path)
            || str_contains($path, '..') || ($body !== null && in_array($method, ['GET', 'HEAD'], true))) {
            throw new SupabaseException('REQUEST_INVALID');
        }
        $headers = $this->config->headers($accessToken);
        if (str_starts_with($path, '/rest/v1/') && !in_array($method, ['GET', 'HEAD'], true)) {
            $headers[] = 'Prefer: return=representation';
        }
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => $this->config->environment === 'local' ? CURLPROTO_HTTP : CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => 5000,
            CURLOPT_TIMEOUT_MS => 15000,
            CURLOPT_VERBOSE => false,
            CURLOPT_FAILONERROR => false,
        ];
        if ($method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        }
        if ($body !== null) {
            try {
                $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new SupabaseException('REQUEST_INVALID');
            }
            $headers[] = 'Content-Type: application/json';
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        $url = $this->config->origin . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        try {
            $result = $this->transport->send($url, $options);
        } catch (\Throwable) {
            throw new SupabaseException('NETWORK_ERROR');
        }
        $status = (int) ($result['status'] ?? 0);
        $errno = (int) ($result['errno'] ?? 0);
        if ($errno !== 0 || ($result['body'] ?? false) === false || $status === 0) {
            throw new SupabaseException($errno === CURLE_OPERATION_TIMEDOUT ? 'TIMEOUT' : 'NETWORK_ERROR');
        }
        if ($status >= 300 && $status < 400) {
            throw new SupabaseException('REDIRECT_BLOCKED', $status);
        }
        if ($status < 200 || $status >= 300) {
            throw new SupabaseException('HTTP_ERROR', $status);
        }
        if ($status === 204 || $status === 205 || $method === 'HEAD') {
            return new SupabaseResponse($status, null);
        }
        $contentType = strtolower(trim(explode(';', (string) ($result['content_type'] ?? ''))[0]));
        if (!preg_match('~\Aapplication/(?:[a-z0-9.-]+\+)?json\z~D', $contentType)) {
            throw new SupabaseException('INVALID_RESPONSE', $status);
        }
        try {
            $data = json_decode($result['body'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new SupabaseException('INVALID_RESPONSE', $status);
        }
        return new SupabaseResponse($status, $data);
    }

    public function __debugInfo(): array
    {
        return ['origin' => $this->config->origin];
    }
}
