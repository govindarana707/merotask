<?php

declare(strict_types=1);

namespace MeroTask\Support;

use JsonException;
use RuntimeException;

require_once __DIR__ . '/Security.php';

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
    private ?AuthenticatedUser $authenticatedUser = null;

    public function withAuthenticatedUser(AuthenticatedUser $user): self
    {
        $request = clone $this;
        $request->authenticatedUser = $user;
        return $request;
    }

    public function user(): AuthenticatedUser
    {
        return $this->authenticatedUser ?? throw ApiSecurity::authenticationRequired();
    }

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

    public static function internalError(): self
    {
        error_log('MeroTask API internal error.');
        return self::error('An unexpected error occurred.', 'INTERNAL_ERROR', [], 500);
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

final class ApiRouter
{
    private const METHODS = ['GET', 'POST', 'PATCH', 'PUT', 'DELETE'];

    private array $routes = [];

    public function __construct(private readonly ?SupabaseHttpClient $supabase = null)
    {
    }

    public function register(
        string $method,
        string $route,
        callable $handler,
        bool $requiresAuthentication = true,
        bool $requiresSessionLock = false
    ): void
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
            'requiresSessionLock' => $requiresSessionLock,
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
            $request = $request->withAuthenticatedUser(ApiSecurity::requireAuthenticatedUser($this->supabase));
        }

        if ($request->method !== 'GET') {
            if ($request->header('Sec-Fetch-Site') === 'cross-site') {
                throw new ApiException('Cross-site mutations are not permitted.', 'CSRF_INVALID', 403);
            }
            $csrfToken = $request->header('X-CSRF-Token');
            ApiSecurity::verifyCsrfToken(is_string($csrfToken) ? $csrfToken : null);
        }

        // Keep the lock only for handlers that mutate session state, such as the
        // two-step task import. Other handlers only read in-memory session data.
        if (!$definition['requiresSessionLock'] && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            $response = ($definition['handler'])($request);

            if (!$response instanceof ApiResponse) {
                throw new \LogicException('API handlers must return an ApiResponse.');
            }

            return $response;
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
        }
    }
}
