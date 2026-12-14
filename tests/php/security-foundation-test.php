<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Support/Api.php';
require_once dirname(__DIR__, 2) . '/app/Support/FlashNotifications.php';

use MeroTask\Support\{ApiException, ApiRequest, ApiResponse, ApiRouter, ApiSecurity, AuthenticatedUser, FlashNotifications, SessionSecurity, SessionTokens, SupabaseConfig, SupabaseHttpClient, SupabaseTransport, Uuid};

function security_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}
function security_failure(string $code, callable $operation, int $status): void
{
    try { $operation(); } catch (ApiException $exception) {
        security_assert($exception->errorCode() === $code && $exception->status() === $status, 'Unexpected security error.');
        return;
    }
    throw new RuntimeException('Expected request rejection: ' . $code);
}

// Isolated HTTP transport fixtures only. Production has no mock-auth mode or verification flag.
final class AuthTransportFixture implements SupabaseTransport
{
    public int $status = 200;
    public int $errno = 0;
    public array $calls = [];
    public array $user = ['id' => '123e4567-e89b-42d3-a456-426614174000', 'role' => 'authenticated', 'is_anonymous' => false];
    public ?array $tokenPair = null;
    public function send(string $url, #[\SensitiveParameter] array $options): array
    {
        $this->calls[] = [$url, $options];
        if (str_contains($url, '/auth/v1/token?grant_type=refresh_token') && $this->tokenPair !== null) {
            return ['status' => $this->status, 'errno' => $this->errno,
                'body' => json_encode($this->tokenPair), 'content_type' => 'application/json'];
        }
        return ['status' => $this->status, 'errno' => $this->errno,
            'body' => json_encode($this->status === 200 ? $this->user : ['message' => 'sensitive-fixture-detail']), 'content_type' => 'application/json'];
    }
}
function fixture_token(array $changes = []): string
{
    $claims = array_replace([
        'sub' => '123e4567-e89b-42d3-a456-426614174000', 'session_id' => '123e4567-e89b-42d3-a456-426614174001',
        'iss' => 'https://example.supabase.co/auth/v1', 'aud' => 'authenticated', 'role' => 'authenticated',
        'iat' => time() - 10, 'exp' => time() + 600,
    ], $changes);
    return 'eyJhbGciOiJIUzI1NiJ9.' . rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=') . '.unverified_test_signature';
}

$oldMode = getenv('MEROTASK_ENV'); $oldApp = getenv('APP_ENV'); $oldLog = ini_get('error_log');
$log = tempnam(sys_get_temp_dir(), 'merotask-security-');
ini_set('error_log', $log);
putenv('MEROTASK_ENV=local'); putenv('APP_ENV=development');
try {
    foreach (['123e4567-e89b-42d3-a456-426614174000', '01890ABC-DEF0-7123-8123-0123456789AB'] as $uuid) {
        security_assert(Uuid::isValid($uuid), 'Valid UUID rejected.');
    }
    foreach ([7, '7', null, [], '', '00000000-0000-0000-0000-000000000000', 'ffffffff-ffff-ffff-ffff-ffffffffffff', '123e4567-e89b-42d3-7456-426614174000', ' 123e4567-e89b-42d3-a456-426614174000', '123e4567e89b42d3a456426614174000'] as $uuid) {
        security_assert(!Uuid::isValid($uuid), 'Malformed identity accepted.');
    }
    security_assert((new ReflectionMethod(AuthenticatedUser::class, '__construct'))->isPrivate(), 'Context is directly constructible.');
    $localSettings = SessionSecurity::cookieSettings();
    security_assert(!$localSettings['secure'] && $localSettings['httponly'] && $localSettings['samesite'] === 'Lax' && $localSettings['domain'] === '', 'Development cookie settings incorrect.');
    putenv('MEROTASK_ENV=hosted');
    security_assert(!SessionSecurity::cookieSettings()['secure'], 'Loopback development cookies are incorrect.');
    putenv('APP_ENV=production');
    security_assert(SessionSecurity::cookieSettings()['secure'], 'Production cookies are not Secure.');
    putenv('APP_ENV=development');
    putenv('MEROTASK_ENV=local');
    $_SERVER['HTTPS'] = 'on';
    security_assert(SessionSecurity::cookieSettings()['secure'], 'HTTPS development cookie is not Secure.');
    unset($_SERVER['HTTPS']);

    $csrf = ApiSecurity::csrfToken();
    security_assert(ini_get('session.use_strict_mode') === '1' && ini_get('session.use_only_cookies') === '1' && ini_get('session.use_trans_sid') === '0', 'Session fixation settings missing.');
    security_assert(session_name() === 'MEROTASK_LOCAL_SESSION', 'Session cookie is not project/environment specific.');
    foreach ([null, '', str_repeat('a', 63), str_repeat('a', 65), "bad\r\n", str_repeat('f', 64)] as $badCsrf) {
        security_failure('CSRF_INVALID', static fn () => ApiSecurity::verifyCsrfToken($badCsrf), 403);
    }
    ApiSecurity::verifyCsrfToken($csrf);
    $rotated = ApiSecurity::rotateCsrfToken();
    security_assert($csrf !== $rotated, 'CSRF did not rotate.');
    security_failure('CSRF_INVALID', static fn () => ApiSecurity::verifyCsrfToken($csrf), 403);
    $_SESSION['_merotask_csrf']['issued'] = time() - SessionSecurity::CSRF_SECONDS;
    security_failure('CSRF_INVALID', static fn () => ApiSecurity::verifyCsrfToken($rotated), 403);

    $transport = new AuthTransportFixture();
    $client = new SupabaseHttpClient(new SupabaseConfig('https://example.supabase.co', 'sb_publishable_' . str_repeat('t', 24)), $transport);
    foreach ([7, '123e4567-e89b-42d3-a456-426614174000', 'malformed'] as $identity) {
        $_SESSION['user_id'] = $identity;
        $_SESSION['verified'] = true;
        security_failure('AUTHENTICATION_REQUIRED', static fn () => ApiSecurity::requireAuthenticatedUser($client), 401);
    }
    security_assert($transport->calls === [], 'Unverified session identities reached authentication transport.');
    $unauthorized = new ApiRouter($client);
    $unauthorized->register('GET', 'private', static fn (ApiRequest $request) => ApiResponse::success(['owner' => $request->user()->id]));
    security_failure('AUTHENTICATION_REQUIRED', static fn () => $unauthorized->dispatch(new ApiRequest(
        'GET', 'private', ['user_id' => $transport->user['id']], ['user_id' => $transport->user['id']],
        ['authorization' => 'Bearer ' . fixture_token()]
    )), 401);
    security_failure('AUTHENTICATION_REQUIRED', static fn () => (new ApiRequest('GET', 'private'))->user(), 401);
    foreach ([['exp' => time() - 1], ['sub' => 7], ['iss' => 'https://unrelated.supabase.co/auth/v1'], ['role' => 'service_role'], ['aud' => 'anon'], ['session_id' => 'bad'], ['iat' => time() + 120], ['nbf' => time() + 120], ['is_anonymous' => true]] as $changes) {
        security_failure('AUTHENTICATION_REQUIRED', static fn () => AuthenticatedUser::verify($client, fixture_token($changes)), 401);
    }
    security_assert($transport->calls === [], 'Invalid claims reached upstream.');
    foreach (['null', '"scalar"', '{broken', '[]'] as $payload) {
        $malformed = 'eyJhbGciOiJIUzI1NiJ9.' . rtrim(strtr(base64_encode($payload), '+/', '-_'), '=') . '.signature';
        security_failure('AUTHENTICATION_REQUIRED', static fn () => AuthenticatedUser::verify($client, $malformed), 401);
    }
    $access = fixture_token(); $refresh = 'refresh-token-security-fixture';
    $transport->status = 401;
    security_failure('AUTHENTICATION_REQUIRED', static fn () => ApiSecurity::establishSession($client, $access, $refresh), 401);
    security_assert(!isset($_SESSION['_merotask_tokens']), 'Unverified token pair was persisted.');
    $transport->status = 200;
    $transport->user['id'] = '123e4567-e89b-42d3-a456-426614174099';
    security_failure('AUTHENTICATION_REQUIRED', static fn () => AuthenticatedUser::verify($client, $access), 401);
    $transport->user['id'] = 'malformed';
    security_failure('AUTHENTICATION_REQUIRED', static fn () => AuthenticatedUser::verify($client, $access), 401);
    $transport->user['id'] = '123e4567-e89b-42d3-a456-426614174000';
    $transport->user['is_anonymous'] = true;
    security_failure('AUTHENTICATION_REQUIRED', static fn () => AuthenticatedUser::verify($client, $access), 401);
    $transport->user['is_anonymous'] = false;
    $transport->user['user_metadata'] = ['user_id' => 'victim', 'role' => 'admin'];
    $oldId = session_id(); $oldCsrf = ApiSecurity::csrfToken();
    $user = ApiSecurity::establishSession($client, $access, $refresh);
    security_assert($user->id === $transport->user['id'] && !isset($_SESSION['user_id']), 'Verified context used legacy identity/metadata.');
    security_assert(session_id() !== $oldId && ApiSecurity::csrfToken() !== $oldCsrf, 'Session establishment did not rotate ID/CSRF.');
    security_assert($transport->calls[array_key_last($transport->calls)][0] === 'https://example.supabase.co/auth/v1/user', 'Identity verifier used an unexpected endpoint.');
    $serialized = serialize($_SESSION['_merotask_tokens']);
    $restored = unserialize($serialized);
    security_assert($restored->accessToken() === $access && $restored->refreshToken() === $refresh, 'Server-side token serialization failed.');
    $persistedId = session_id();
    $verifiedCallCount = count($transport->calls);
    session_write_close();
    SessionSecurity::start();
    security_assert(session_id() === $persistedId && ApiSecurity::requireAuthenticatedUser($client)->id === $user->id, 'Stored credentials did not survive a server-side session reload.');
    security_assert(count($transport->calls) === $verifiedCallCount, 'A live server-side session repeated remote user verification.');
    $json = json_encode(ApiResponse::success(['context' => $user, 'session' => $_SESSION])->payload());
    ob_start(); var_dump($_SESSION['_merotask_tokens']); $debug = ob_get_clean();
    security_assert(!str_contains($json . $debug, $access) && !str_contains($json . $debug, $refresh), 'Token JSON/debug leakage.');

    $router = new ApiRouter($client);
    $router->register('GET', 'private', static fn (ApiRequest $request) => ApiResponse::success(['owner' => $request->user()->id]));
    $router->register('POST', 'private', static fn (ApiRequest $request) => ApiResponse::success(['owner' => $request->user()->id]));
    $result = $router->dispatch(new ApiRequest('GET', 'private', ['user_id' => 'victim'], ['user_id' => 'victim']));
    security_assert($result->payload()['data']['owner'] === $user->id, 'Client-supplied owner was trusted.');
    $verifiedCallCount = count($transport->calls);
    $router->dispatch(new ApiRequest('GET', 'private'));
    security_assert(count($transport->calls) === $verifiedCallCount, 'A protected API dispatch repeated remote user verification.');
    $csrf = ApiSecurity::csrfToken();
    security_failure('CSRF_INVALID', static fn () => $router->dispatch(new ApiRequest('POST', 'private', [], ['_csrf' => $csrf])), 403);
    security_failure('CSRF_INVALID', static fn () => $router->dispatch(new ApiRequest('POST', 'private', [], [], ['x-csrf-token' => $csrf, 'sec-fetch-site' => 'cross-site'])), 403);
    security_assert($router->dispatch(new ApiRequest('POST', 'private', [], [], ['x-csrf-token' => $csrf]))->status() === 200, 'Authorized CSRF-protected request failed.');
    SessionSecurity::start();
    unset($_SESSION['_merotask_verified_user']);
    $transport->errno = CURLE_OPERATION_TIMEDOUT;
    security_failure('AUTH_VERIFICATION_UNAVAILABLE', static fn () => ApiSecurity::requireAuthenticatedUser($client), 503);
    security_assert(isset($_SESSION['_merotask_tokens']), 'Transient verifier failure discarded refresh credentials.');
    $transport->errno = 0; $transport->status = 401;
    unset($_SESSION['_merotask_verified_user']);
    security_failure('AUTHENTICATION_REQUIRED', static fn () => ApiSecurity::requireAuthenticatedUser($client), 401);
    security_assert(!isset($_SESSION['_merotask_tokens']), 'Rejected credentials remained authenticated.');
    $transport->status = 200;

    $refreshedAccess = fixture_token(['exp' => time() + 600]);
    $transport->tokenPair = ['access_token' => $refreshedAccess, 'refresh_token' => 'rotated-refresh-token-security-fixture'];
    $_SESSION['_merotask_tokens'] = new SessionTokens(fixture_token(['exp' => time() + 10]), 'refresh-token-security-fixture', time() + 10);
    unset($_SESSION['_merotask_verified_user']);
    $beforeRefresh = count($transport->calls);
    $refreshedUser = ApiSecurity::requireAuthenticatedUser($client);
    security_assert($refreshedUser->id === $user->id && count($transport->calls) === $beforeRefresh + 2, 'An expiring token was not refreshed and verified exactly once.');
    security_assert($_SESSION['_merotask_tokens']->accessToken() === $refreshedAccess, 'The refreshed access token was not saved to the server session.');
    $afterRefresh = count($transport->calls);
    ApiSecurity::requireAuthenticatedUser($client);
    security_assert(count($transport->calls) === $afterRefresh, 'The refreshed verified session was not reused.');
    $transport->tokenPair = null;

    $_SESSION['_merotask_tokens'] = new SessionTokens(fixture_token(['exp' => time() - 1]), $refresh, time() + 600);
    unset($_SESSION['_merotask_verified_user']);
    $beforeExpiryCheck = count($transport->calls);
    security_failure('AUTHENTICATION_REQUIRED', static fn () => ApiSecurity::requireAuthenticatedUser($client), 401);
    security_assert(count($transport->calls) === $beforeExpiryCheck, 'Expired token was sent upstream.');
    security_assert(($_SESSION['_merotask_flash_notification']['event'] ?? null) === 'session_expired', 'Rejected authenticated context did not create a session-expired flash.');
    ApiSecurity::establishSession($client, $access, $refresh);
    $oldId = session_id(); $csrf = ApiSecurity::csrfToken();
    $_SESSION['_merotask_lifecycle']['created'] = time() - 1000;
    $_SESSION['_merotask_lifecycle']['regenerated'] = time() - SessionSecurity::REGENERATE_SECONDS;
    SessionSecurity::start();
    security_assert(session_id() !== $oldId && isset($_SESSION['_merotask_tokens']), 'Periodic regeneration lost authentication or retained ID.');
    security_failure('CSRF_INVALID', static fn () => ApiSecurity::verifyCsrfToken($csrf), 403);
    foreach (['idle', 'absolute', 'corrupt'] as $scenario) {
        unset($_SESSION['_merotask_flash_notification']);
        ApiSecurity::establishSession($client, $access, $refresh);
        $oldId = session_id();
        if ($scenario === 'idle') {
            $_SESSION['_merotask_lifecycle'] = ['created' => time() - 2000, 'seen' => time() - SessionSecurity::IDLE_SECONDS, 'regenerated' => time() - 1000];
        } elseif ($scenario === 'absolute') {
            $_SESSION['_merotask_lifecycle'] = ['created' => time() - SessionSecurity::ABSOLUTE_SECONDS, 'seen' => time(), 'regenerated' => time()];
        } else { $_SESSION['_merotask_lifecycle']['seen'] = 'untrusted'; }
        security_failure('AUTHENTICATION_REQUIRED', static fn () => ApiSecurity::requireAuthenticatedUser($client), 401);
        security_assert(session_id() !== $oldId && !isset($_SESSION['_merotask_tokens']), 'Expired/corrupt session retained credentials.');
        if ($scenario === 'corrupt') {
            security_assert(!isset($_SESSION['_merotask_flash_notification']), 'Corrupt session was reported as an ordinary expiry.');
        } else {
            $expiredNotice = FlashNotifications::take('login');
            security_assert(($expiredNotice['message'] ?? null) === 'Your session has expired. Please log in again.'
                && ($expiredNotice['type'] ?? null) === 'warning'
                && !isset($_SESSION['_merotask_flash_notification']), 'Session-expired flash was missing or not one-time.');
        }
    }
    FlashNotifications::put('login_success');
    security_assert(FlashNotifications::take('login') === null, 'Login flash was consumed by the wrong page.');
    $loginNotice = FlashNotifications::take('dashboard');
    security_assert(($loginNotice['message'] ?? null) === 'Welcome back!' && FlashNotifications::take('dashboard') === null, 'Login flash was not one-time.');
    ApiSecurity::establishSession($client, $access, $refresh);
    SessionSecurity::invalidate();
    security_assert(session_status() !== PHP_SESSION_ACTIVE && $_SESSION === [] && session_id() === '', 'Session invalidation incomplete.');
    security_failure('AUTHENTICATION_REQUIRED', static fn () => ApiSecurity::requireAuthenticatedUser($client), 401);
    try { throw new RuntimeException('sensitive-fixture-detail ' . $access); }
    catch (Throwable) { $error = ApiResponse::internalError(); }
    security_assert($error->status() === 500 && $error->payload()['code'] === 'INTERNAL_ERROR', 'Internal error contract changed.');
    $logs = file_get_contents($log);
    foreach ([$access, $refresh, 'sensitive-fixture-detail'] as $secret) {
        security_assert(!str_contains($logs . json_encode($error->payload()), $secret), 'Sensitive detail leaked to logs/error response.');
    }
    SessionSecurity::invalidate();
    session_name('UNRELATED_SESSION');
    session_start();
    try {
        SessionSecurity::start();
        throw new LogicException('Foreign pre-started session was adopted.');
    } catch (RuntimeException $exception) {
        security_assert($exception->getMessage() === 'An incompatible session was started before API security.', 'Unexpected pre-started session handling.');
    }
    $_SESSION = []; session_destroy(); session_id('');
    echo "Security foundation tests passed (UUID, verified context, session lifecycle, token redaction, CSRF, guards, error privacy).\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) { SessionSecurity::invalidate(); }
    putenv($oldMode === false ? 'MEROTASK_ENV' : 'MEROTASK_ENV=' . $oldMode);
    putenv($oldApp === false ? 'APP_ENV' : 'APP_ENV=' . $oldApp);
    ini_set('error_log', $oldLog);
    unlink($log);
}
