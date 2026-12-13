<?php

declare(strict_types=1);

date_default_timezone_set('UTC');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$projectRoot = dirname(__DIR__);

require_once $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'helpers.php';
require_once $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'Api.php';

use MeroTask\Support\ApiException;
use MeroTask\Support\ApiRequest;
use MeroTask\Support\ApiResponse;
use MeroTask\Support\ApiRouter;

try {
    $request = ApiRequest::fromGlobals();
    $router = new ApiRouter();
    $registerRoutes = require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Api' . DIRECTORY_SEPARATOR . 'routes.php';
    $registerRoutes($router);
    $router->dispatch($request)->send();
} catch (ApiException $exception) {
    ApiResponse::error(
        $exception->getMessage(),
        $exception->errorCode(),
        $exception->errors(),
        $exception->status(),
        $exception->headers()
    )->send();
} catch (Throwable $exception) {
    error_log(sprintf('MeroTask API internal error (%s).', get_class($exception)));
    ApiResponse::error('An unexpected error occurred.', 'INTERNAL_ERROR', [], 500)->send();
}
