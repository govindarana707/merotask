<?php

declare(strict_types=1);

date_default_timezone_set('UTC');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/app/Support/Performance.php';
\MeroTask\Support\Performance::start();

require_once $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'helpers.php';
require_once $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'Api.php';

use MeroTask\Support\ApiException;
use MeroTask\Support\ApiRequest;
use MeroTask\Support\ApiResponse;
use MeroTask\Support\ApiRouter;

try {
    $request = ApiRequest::fromGlobals();
    $supabase = $request->route === 'csrf' ? null : require $projectRoot . '/config/supabase.php';
    $router = new ApiRouter($supabase);
    $registerRoutes = require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Api' . DIRECTORY_SEPARATOR . 'routes.php';
    $registerRoutes($router, $supabase);
    $router->dispatch($request)->send();
} catch (ApiException $exception) {
    ApiResponse::error(
        $exception->getMessage(),
        $exception->errorCode(),
        $exception->errors(),
        $exception->status(),
        $exception->headers()
    )->send();
} catch (Throwable) {
    ApiResponse::internalError()->send();
}
