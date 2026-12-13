<?php

declare(strict_types=1);

// Explicit opt-in CLI check: exactly one read-only request, no response body output.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $client = require dirname(__DIR__, 2) . '/config/supabase.php';
    $response = $client->request('GET', '/auth/v1/settings');
    if (!is_array($response->data)) {
        throw new \MeroTask\Support\SupabaseException('INVALID_RESPONSE', $response->status);
    }
    echo 'Supabase read-only connection verified (HTTP ' . $response->status . ').' . PHP_EOL;
} catch (\MeroTask\Support\SupabaseException $exception) {
    fwrite(STDERR, $exception->errorCode . ': ' . $exception->getMessage() . PHP_EOL);
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, 'Supabase configuration could not be loaded.' . PHP_EOL);
    exit(1);
}
