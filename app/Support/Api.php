<?php

declare(strict_types=1);

namespace MeroTask\Support;

use JsonException;
use RuntimeException;

final class ApiException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly int $status,
        private readonly array $errors = [],
        private readonly array $headers = []
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public static function validation(array $errors, string $message = 'Please correct the highlighted fields.'): self
    {
        return new self($message, 'VALIDATION_ERROR', 422, $errors);
    }
}

final class ApiRequest
{
    public function __construct(
        public readonly string $method,
        public readonly string $route,
        public readonly array $query = [],
        public readonly array $body = [],
        private readonly array $headers = [],
        public readonly array $files = []
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $route = $_GET['route'] ?? '';

        if (!is_string($route)) {
            throw new ApiException('The requested route is invalid.', 'INVALID_ROUTE', 400);
        }

        $route = trim($route, '/');

        if ($route !== '' && !preg_match('~^[a-z0-9][a-z0-9/_-]*$~', $route)) {
            throw new ApiException('The requested route is invalid.', 'INVALID_ROUTE', 400);
        }

        $headers = [];

        if (function_exists('getallheaders')) {
            foreach (getallheaders() ?: [] as $name => $value) {
                $headers[strtolower((string) $name)] = (string) $value;
            }
        }

        if (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            $headers['x-csrf-token'] = (string) $_SERVER['HTTP_X_CSRF_TOKEN'];
        }

        $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        $rawBody = file_get_contents('php://input');

        if ($rawBody === false) {
            throw new ApiException('The request body could not be read.', 'INVALID_REQUEST_BODY', 400);
        }

        $body = self::parseBody($method, $contentType, $rawBody);
        $query = $_GET;
        unset($query['route']);

        return new self($method, $route, $query, $body, $headers, $_FILES);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    private static function parseBody(string $method, string $contentType, string $rawBody): array
    {
        if ($contentType === 'multipart/form-data' && $method === 'POST') {
            return $_POST;
        }

        if ($contentType === 'application/x-www-form-urlencoded') {
            if ($rawBody === '') {
                return $_POST;
            }

            parse_str($rawBody, $body);

            return $body;
        }

        if ($rawBody === '') {
            return [];
        }

        if ($contentType === 'application/json') {
            try {
                $decodedObject = json_decode($rawBody, false, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new ApiException('The request body must contain valid JSON.', 'INVALID_JSON', 400);
            }

            if (!is_object($decodedObject)) {
                throw new ApiException('The JSON request body must be an object.', 'INVALID_JSON_SHAPE', 400);
            }

            return json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        }

        throw new ApiException('The request content type is not supported.', 'UNSUPPORTED_MEDIA_TYPE', 415);
    }
}

final class ApiResponse
{
    private function __construct(
        private readonly int $status,
        private readonly array $payload,
        private readonly array $headers = []
    ) {
    }

    public static function success(mixed $data = null, string $message = 'Operation completed successfully.', int $status = 200): self
    {
        return new self($status, [
            'success' => true,
            'message' => $message,
            'data' => $data ?? new \stdClass(),
        ]);
    }

    public static function error(
        string $message,
        string $code,
        array $errors = [],
        int $status = 400,
        array $headers = []
    ): self {
        return new self($status, [
            'success' => false,
            'message' => $message,
            'code' => $code,
            'errors' => (object) $errors,
        ], $headers);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function payload(): array
    {
        return $this->payload;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        try {
            echo json_encode($this->payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (JsonException) {
            http_response_code(500);
            echo '{"success":false,"message":"An unexpected error occurred.","code":"INTERNAL_ERROR","errors":{}}';
        }
    }
}

final class ApiSecurity
{
    public static function csrfToken(): string
    {
        self::startSession();

        if (!isset($_SESSION['merotask_csrf_token']) || !is_string($_SESSION['merotask_csrf_token'])) {
            $_SESSION['merotask_csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['merotask_csrf_token'];
    }

    public static function verifyCsrfToken(?string $token): void
    {
        $expected = self::csrfToken();

        if ($token === null || !hash_equals($expected, $token)) {
            throw new ApiException('Your session token is invalid or expired. Refresh the page and try again.', 'CSRF_INVALID', 403);
        }
    }

    public static function requireAuthenticatedUser(): int
    {
        self::startSession();
        $userId = $_SESSION['user_id'] ?? null;

        if ((!is_int($userId) && !is_string($userId)) || !ctype_digit((string) $userId) || (int) $userId < 1) {
            throw new ApiException('Authentication is required for this operation.', 'AUTHENTICATION_REQUIRED', 401);
        }

        return (int) $userId;
    }

    private static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        $https = isset($_SERVER['HTTPS']) && in_array(strtolower((string) $_SERVER['HTTPS']), ['on', '1'], true);
        $sessionPath = function_exists('app_base_path') ? app_base_path() : '';

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $sessionPath === '' ? '/' : $sessionPath,
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!session_start()) {
            throw new RuntimeException('Unable to start the API session.');
        }
    }
}

final class ApiRouter
{
    private const METHODS = ['GET', 'POST', 'PATCH', 'PUT', 'DELETE'];

    private array $routes = [];

    public function register(string $method, string $route, callable $handler, bool $requiresAuthentication = true): void
    {
        $method = strtoupper($method);
        $route = trim($route, '/');

        if (!in_array($method, self::METHODS, true) || $route === '' || !preg_match('~^[a-z0-9][a-z0-9/_-]*$~', $route)) {
            throw new \InvalidArgumentException('The API route definition is invalid.');
        }

        if (isset($this->routes[$route][$method])) {
            throw new \LogicException('The API route is already registered.');
        }

        $this->routes[$route][$method] = [
            'handler' => $handler,
            'requiresAuthentication' => $requiresAuthentication,
        ];
    }

    public function dispatch(ApiRequest $request): ApiResponse
    {
        if (!in_array($request->method, self::METHODS, true)) {
            throw new ApiException('The HTTP method is not supported.', 'METHOD_NOT_ALLOWED', 405, [], [
                'Allow' => implode(', ', self::METHODS),
            ]);
        }

        if (!isset($this->routes[$request->route])) {
            throw new ApiException('The requested API route was not found.', 'API_NOT_FOUND', 404);
        }

        $routeMethods = $this->routes[$request->route];

        if (!isset($routeMethods[$request->method])) {
            throw new ApiException(
                'The HTTP method is not allowed for this route.',
                'METHOD_NOT_ALLOWED',
                405,
                [],
                ['Allow' => implode(', ', array_keys($routeMethods))]
            );
        }

        $definition = $routeMethods[$request->method];

        if ($definition['requiresAuthentication']) {
            ApiSecurity::requireAuthenticatedUser();
        }

        if ($request->method !== 'GET') {
            $csrfToken = $request->header('X-CSRF-Token') ?? ($request->body['_csrf'] ?? null);
            ApiSecurity::verifyCsrfToken(is_string($csrfToken) ? $csrfToken : null);
        }

        $response = ($definition['handler'])($request);

        if (!$response instanceof ApiResponse) {
            throw new \LogicException('API handlers must return an ApiResponse.');
        }

        return $response;
    }
}
