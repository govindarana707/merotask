<?php

declare(strict_types=1);

namespace MeroTask\Support;

use JsonException;
use JsonSerializable;
use RuntimeException;

require_once __DIR__ . '/Environment.php';
require_once __DIR__ . '/Supabase.php';

final class Uuid
{
    public static function generate():string
    {
        $bytes=random_bytes(16);$bytes[6]=chr((ord($bytes[6])&15)|64);$bytes[8]=chr((ord($bytes[8])&63)|128);
        $hex=bin2hex($bytes);return substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20);
    }
    public static function isValid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/iD', $value) === 1;
    }
}

final class AuthenticatedUser implements JsonSerializable
{
    private string $tokenFingerprint = '';

    private function __construct(public readonly string $id, public readonly int $expiresAt, public readonly string $displayName = 'Member')
    {
    }

    /** Claims are only constraints; Supabase Auth must verify the token before a context exists. */
    public static function verify(SupabaseHttpClient $client, #[\SensitiveParameter] string $accessToken): self
    {
        if (strlen($accessToken) > 16384 || !preg_match('/\A[A-Za-z0-9_-]+\.([A-Za-z0-9_-]+)\.[A-Za-z0-9_-]+\z/D', $accessToken, $matches)) {
            throw ApiSecurity::authenticationRequired();
        }
        try {
            $payload = strtr($matches[1], '-_', '+/');
            $decoded = base64_decode($payload . str_repeat('=', (4 - strlen($payload) % 4) % 4), true);
            $claims = json_decode($decoded === false ? '' : $decoded, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ApiSecurity::authenticationRequired();
        }
        if (!is_array($claims)) { throw ApiSecurity::authenticationRequired(); }
        $audience = $claims['aud'] ?? null;
        if (!Uuid::isValid($claims['sub'] ?? null)
            || !Uuid::isValid($claims['session_id'] ?? null)
            || !is_int($claims['exp'] ?? null) || $claims['exp'] <= time()
            || !is_int($claims['iat'] ?? null) || $claims['iat'] > time() + 60 || $claims['iat'] >= $claims['exp']
            || ($claims['iss'] ?? null) !== $client->origin() . '/auth/v1'
            || ($claims['role'] ?? null) !== 'authenticated'
            || ($claims['is_anonymous'] ?? false) !== false
            || !($audience === 'authenticated' || (is_array($audience) && in_array('authenticated', $audience, true)))
            || (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > time()))) {
            throw ApiSecurity::authenticationRequired();
        }
        $response = $client->request('GET', '/auth/v1/user', accessToken: $accessToken);
        $user = $response->data;
        if ($response->status !== 200 || !is_array($user) || !Uuid::isValid($user['id'] ?? null)
            || strtolower($user['id']) !== strtolower($claims['sub'])
            || ($user['role'] ?? null) !== 'authenticated' || ($user['is_anonymous'] ?? false) !== false) {
            throw ApiSecurity::authenticationRequired();
        }
        $name = $user['user_metadata']['full_name'] ?? 'Member';
        $context = new self(strtolower($user['id']), $claims['exp'], is_string($name) && trim($name) !== '' ? substr(trim($name), 0, 120) : 'Member');
        $context->tokenFingerprint = hash('sha256', $accessToken);
        return $context;
    }

    public function matchesAccessToken(#[\SensitiveParameter] string $accessToken): bool
    {
        return $this->tokenFingerprint !== '' && hash_equals($this->tokenFingerprint, hash('sha256', $accessToken));
    }

    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'expiresAt' => $this->expiresAt, 'displayName' => $this->displayName];
    }

    public function jsonSerialize(): array
    {
        return ['id' => $this->id];
    }
}

/** PHP's server-side session serializer stores these private fields; JSON/debug output never does. */
final class SessionTokens implements JsonSerializable
{
    public function __construct(
        #[\SensitiveParameter] private readonly string $access,
        #[\SensitiveParameter] private readonly string $refresh,
        public readonly int $expiresAt
    ) {
    }

    public function accessToken(): string { return $this->access; }
    public function refreshToken(): string { return $this->refresh; }
    public function jsonSerialize(): array { return []; }
    public function __debugInfo(): array { return ['tokens' => '[redacted]', 'expiresAt' => $this->expiresAt]; }
}

final class SessionSecurity
{
    public const IDLE_SECONDS = 1800;
    public const ABSOLUTE_SECONDS = 28800;
    public const REGENERATE_SECONDS = 900;
    public const CSRF_SECONDS = 1800;

    public static function cookieSettings(): array
    {
        $mode = getenv('MEROTASK_ENV') === false ? 'hosted' : getenv('MEROTASK_ENV');
        if (!in_array($mode, ['local', 'hosted'], true)) {
            throw new RuntimeException('Invalid session environment.');
        }
        $values = Environment::read(dirname(__DIR__, 2) . ($mode === 'local' ? '/.env.local' : '/.env'));
        $appEnvironment = getenv('APP_ENV') === false ? ($values['APP_ENV'] ?? 'production') : getenv('APP_ENV');
        $https = in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true);
        $localDevelopment = $appEnvironment === 'development'
            && (PHP_SAPI === 'cli' || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true));
        if ($mode === 'local' && !$localDevelopment) {
            throw new RuntimeException('Local sessions require loopback development mode.');
        }
        if (!$https && !$localDevelopment && PHP_SAPI !== 'cli') {
            throw new ApiException('HTTPS is required for this request.', 'HTTPS_REQUIRED', 403);
        }
        $base = function_exists('app_base_path') ? app_base_path() : '';
        return [
            'lifetime' => 0, 'path' => $base === '' ? '/' : $base, 'domain' => '',
            'secure' => $https || !$localDevelopment, 'httponly' => true, 'samesite' => 'Lax',
        ];
    }

    public static function start(): void
    {
        $settings = self::cookieSettings();
        $name = getenv('MEROTASK_ENV') === 'local' ? 'MEROTASK_LOCAL_SESSION' : 'MEROTASK_HOSTED_SESSION';
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $directory = dirname(__DIR__, 2) . '/.runtime/sessions';
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('Unable to prepare private session storage.');
            }
            if (ini_get('session.save_handler') !== 'files') {
                throw new RuntimeException('The session storage handler requires a security review.');
            }
            ini_set('session.save_path', $directory);
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_trans_sid', '0');
            ini_set('session.gc_maxlifetime', (string) self::ABSOLUTE_SECONDS);
            session_name($name);
            if (!session_set_cookie_params($settings) || ini_get('session.save_path') !== $directory
                || ini_get('session.use_strict_mode') !== '1' || ini_get('session.use_only_cookies') !== '1'
                || ini_get('session.use_trans_sid') !== '0' || session_name() !== $name) {
                throw new RuntimeException('Unable to enforce API session settings.');
            }
            // Engine warnings can include session file paths/IDs; the API emits only a fixed error.
            $sessionStarted = hrtime(true);
            try {
                if (!@session_start()) { throw new RuntimeException('Unable to start the API session.'); }
            } finally {
                Performance::record('session', (hrtime(true) - $sessionStarted) / 1e6, 'Session open and lock wait');
            }
        } else {
            $actual = session_get_cookie_params();
            if (session_name() !== $name || ini_get('session.use_strict_mode') !== '1'
                || ini_get('session.use_only_cookies') !== '1' || !$actual['httponly']
                || ini_get('session.use_trans_sid') !== '0' || $actual['lifetime'] !== 0
                || $actual['secure'] !== $settings['secure'] || ($actual['samesite'] ?? '') !== 'Lax'
                || $actual['path'] !== $settings['path'] || $actual['domain'] !== '') {
                throw new RuntimeException('An incompatible session was started before API security.');
            }
        }
        $now = time();
        $state = $_SESSION['_merotask_lifecycle'] ?? null;
        $expiredAuthenticatedSession = ($_SESSION['_merotask_tokens'] ?? null) instanceof SessionTokens
            && is_array($state) && is_int($state['created'] ?? null) && is_int($state['seen'] ?? null)
            && is_int($state['regenerated'] ?? null) && $state['created'] <= $now && $state['seen'] <= $now
            && $state['regenerated'] <= $now && $state['seen'] >= $state['created']
            && $state['regenerated'] >= $state['created']
            && ($now - $state['created'] >= self::ABSOLUTE_SECONDS || $now - $state['seen'] >= self::IDLE_SECONDS);
        if (!is_array($state) || !is_int($state['created'] ?? null) || !is_int($state['seen'] ?? null)
            || !is_int($state['regenerated'] ?? null) || $state['created'] > $now || $state['seen'] > $now
            || $state['regenerated'] > $now || $state['seen'] < $state['created'] || $state['regenerated'] < $state['created']
            || $now - $state['created'] >= self::ABSOLUTE_SECONDS || $now - $state['seen'] >= self::IDLE_SECONDS) {
            $_SESSION = [];
            self::regenerateActive();
            $_SESSION['_merotask_lifecycle'] = ['created' => $now, 'seen' => $now, 'regenerated' => $now];
            if ($expiredAuthenticatedSession) {
                $_SESSION['_merotask_flash_notification'] = ['event' => 'session_expired', 'created' => $now];
            }
        } else {
            $_SESSION['_merotask_lifecycle']['seen'] = $now;
            if ($now - $state['regenerated'] >= self::REGENERATE_SECONDS) { self::regenerateActive(); }
        }
    }

    private static function regenerateActive(): void
    {
        if (!@session_regenerate_id(true)) { throw new RuntimeException('Unable to regenerate the API session.'); }
        $_SESSION['_merotask_lifecycle']['regenerated'] = time();
        self::writeCsrf();
    }

    public static function regenerate(): void
    {
        self::start();
        self::regenerateActive();
    }

    private static function writeCsrf(): string
    {
        $token = bin2hex(random_bytes(32));
        $_SESSION['_merotask_csrf'] = ['token' => $token, 'issued' => time()];
        return $token;
    }

    public static function rotateCsrf(): string { self::start(); return self::writeCsrf(); }

    public static function csrf(): string
    {
        self::start();
        $state = $_SESSION['_merotask_csrf'] ?? null;
        if (!is_array($state) || !is_string($state['token'] ?? null)
            || preg_match('/\A[a-f0-9]{64}\z/D', $state['token']) !== 1
            || !is_int($state['issued'] ?? null) || $state['issued'] > time()
            || time() - $state['issued'] >= self::CSRF_SECONDS) {
            return self::writeCsrf();
        }
        return $state['token'];
    }

    public static function invalidate(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $settings = self::cookieSettings();
            unset($settings['lifetime']);
            setcookie(session_name(), '', ['expires' => time() - 42000] + $settings);
        }
        if (!@session_destroy()) { throw new RuntimeException('Unable to invalidate the API session.'); }
        session_id('');
    }
}

final class ApiSecurity
{
    public static function authenticationRequired(): ApiException
    {
        return new ApiException('Authentication is required for this operation.', 'AUTHENTICATION_REQUIRED', 401);
    }

    public static function csrfToken(): string { return SessionSecurity::csrf(); }
    public static function rotateCsrfToken(): string { return SessionSecurity::rotateCsrf(); }

    public static function verifyCsrfToken(#[\SensitiveParameter] ?string $token): void
    {
        $expected = SessionSecurity::csrf();
        if ($token === null || preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1 || !hash_equals($expected, $token)) {
            throw new ApiException('Your session token is invalid or expired. Refresh the page and try again.', 'CSRF_INVALID', 403);
        }
    }

    /** Accept only the server-received token pair after an Auth exchange. */
    public static function establishSession(
        SupabaseHttpClient $client,
        #[\SensitiveParameter] string $accessToken,
        #[\SensitiveParameter] string $refreshToken
    ): AuthenticatedUser {
        if (preg_match('/\A[\x21-\x7e]{8,4096}\z/D', $refreshToken) !== 1) { throw self::authenticationRequired(); }
        $user = self::verifyUser($client, $accessToken);
        SessionSecurity::regenerate();
        unset($_SESSION['user_id']);
        $_SESSION['_merotask_tokens'] = new SessionTokens($accessToken, $refreshToken, $user->expiresAt);
        $_SESSION['_merotask_verified_user'] = $user;
        return $user;
    }

    private static function verifyUser(SupabaseHttpClient $client, #[\SensitiveParameter] string $token): AuthenticatedUser
    {
        try {
            return AuthenticatedUser::verify($client, $token);
        } catch (SupabaseException $exception) {
            if ($exception->errorCode === 'HTTP_ERROR' && in_array($exception->httpStatus, [400, 401, 403], true)) {
                throw self::authenticationRequired();
            }
            throw new ApiException('Authentication verification is temporarily unavailable.', 'AUTH_VERIFICATION_UNAVAILABLE', 503);
        }
    }

    public static function requireAuthenticatedUser(?SupabaseHttpClient $client = null): AuthenticatedUser
    {
        SessionSecurity::start();
        $tokens = $_SESSION['_merotask_tokens'] ?? null;
        if (!$tokens instanceof SessionTokens) { throw self::authenticationRequired(); }
        $client ??= require dirname(__DIR__, 2) . '/config/supabase.php';
        if ($tokens->expiresAt <= time() + 30) {
            try {
                $response = $client->request('POST', '/auth/v1/token', ['refresh_token' => $tokens->refreshToken()], query: ['grant_type' => 'refresh_token']);
                $pair = $response->data;
                if (!is_array($pair) || !is_string($pair['access_token'] ?? null) || !is_string($pair['refresh_token'] ?? null)) {
                    throw new SupabaseException('INVALID_RESPONSE');
                }
                $user = self::verifyUser($client, $pair['access_token']);
                $_SESSION['_merotask_tokens'] = new SessionTokens($pair['access_token'], $pair['refresh_token'], $user->expiresAt);
                $_SESSION['_merotask_verified_user'] = $user;
                return $user;
            } catch (SupabaseException $error) {
                if (in_array($error->httpStatus, [400, 401, 403], true)) {
                    $_SESSION['_merotask_flash_notification'] = ['event' => 'session_expired', 'created' => time()];
                    unset($_SESSION['_merotask_tokens']);
                    unset($_SESSION['_merotask_verified_user']);
                    SessionSecurity::regenerate();
                    throw self::authenticationRequired();
                }
                throw new ApiException('Account service is temporarily unavailable.', 'AUTH_VERIFICATION_UNAVAILABLE', 503);
            } catch (ApiException $error) {
                if ($error->status() === 401) {
                    $_SESSION['_merotask_flash_notification'] = ['event' => 'session_expired', 'created' => time()];
                    unset($_SESSION['_merotask_tokens']);
                    unset($_SESSION['_merotask_verified_user']);
                    SessionSecurity::regenerate();
                    throw self::authenticationRequired();
                }
                throw $error;
            }
        }
        $cachedUser = $_SESSION['_merotask_verified_user'] ?? null;
        if ($cachedUser instanceof AuthenticatedUser
            && $cachedUser->expiresAt === $tokens->expiresAt
            && $cachedUser->expiresAt > time() + 30
            && $cachedUser->matchesAccessToken($tokens->accessToken())) {
            return $cachedUser;
        }
        try {
            $user = self::verifyUser($client, $tokens->accessToken());
            $_SESSION['_merotask_verified_user'] = $user;
            return $user;
        } catch (ApiException $exception) {
            if ($exception->status() === 401) {
                $_SESSION['_merotask_flash_notification'] = ['event' => 'session_expired', 'created' => time()];
                unset($_SESSION['_merotask_tokens']);
                unset($_SESSION['_merotask_verified_user']);
                SessionSecurity::regenerate();
            }
            throw $exception;
        }
    }
}
