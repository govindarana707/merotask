<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'helpers.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'Api.php';

use MeroTask\Support\ApiException;
use MeroTask\Support\ApiRequest;
use MeroTask\Support\ApiResponse;
use MeroTask\Support\ApiRouter;
use MeroTask\Support\ApiSecurity;

function assert_api(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$router = new ApiRouter();
$handlerCalled = false;
$sessionClosedInHandler = false;
$router->register(
    'POST',
    'probe',
    static function (ApiRequest $request) use (&$handlerCalled, &$sessionClosedInHandler): ApiResponse {
        $handlerCalled = true;
        $sessionClosedInHandler = session_status() === PHP_SESSION_NONE;

        return ApiResponse::success(['accepted' => true]);
    },
    false
);
$router->register(
    'GET',
    'private',
    static fn (ApiRequest $request): ApiResponse => ApiResponse::success(['private' => true])
);

try {
    $router->dispatch(new ApiRequest('POST', 'probe'));
    throw new RuntimeException('A mutation without a CSRF token was accepted.');
} catch (ApiException $exception) {
    assert_api($exception->errorCode() === 'CSRF_INVALID', 'Missing CSRF token did not return CSRF_INVALID.');
    assert_api($exception->status() === 403, 'Missing CSRF token did not return HTTP 403.');
}
assert_api(!$handlerCalled, 'The mutation handler ran before CSRF verification.');

$token = ApiSecurity::csrfToken();
$success = $router->dispatch(new ApiRequest('POST', 'probe', [], [], ['x-csrf-token' => $token]));
assert_api($success->status() === 200, 'A mutation with a valid CSRF token did not succeed.');
assert_api($success->payload()['data']['accepted'] === true, 'The success response data was not preserved.');
assert_api($sessionClosedInHandler, 'The session lock remained open while the API handler ran.');

try {
    $router->dispatch(new ApiRequest('GET', 'private'));
    throw new RuntimeException('An unauthenticated protected route was accepted.');
} catch (ApiException $exception) {
    assert_api($exception->errorCode() === 'AUTHENTICATION_REQUIRED', 'Protected route did not fail closed.');
    assert_api($exception->status() === 401, 'Protected route did not return HTTP 401.');
}

$_SESSION['user_id'] = 7;
try {
    $router->dispatch(new ApiRequest('GET', 'private'));
    throw new RuntimeException('A legacy integer session identity was accepted.');
} catch (ApiException $exception) {
    assert_api($exception->status() === 401, 'Legacy session identity did not fail closed.');
}
unset($_SESSION['user_id']);

try {
    $router->dispatch(new ApiRequest('GET', 'probe'));
    throw new RuntimeException('A method mismatch was accepted.');
} catch (ApiException $exception) {
    assert_api($exception->errorCode() === 'METHOD_NOT_ALLOWED', 'A method mismatch did not return METHOD_NOT_ALLOWED.');
    assert_api($exception->headers()['Allow'] === 'POST', 'The method mismatch did not report its allowed method.');
}

$validation = ApiException::validation(['name' => ['Task name is required.']]);
assert_api($validation->status() === 422, 'Validation errors did not use HTTP 422.');
assert_api($validation->errorCode() === 'VALIDATION_ERROR', 'Validation errors did not use the standard code.');

fwrite(STDOUT, "API foundation tests passed.\n");
