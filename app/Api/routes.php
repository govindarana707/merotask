<?php

declare(strict_types=1);

use MeroTask\Support\ApiRequest;
use MeroTask\Support\ApiResponse;
use MeroTask\Support\ApiRouter;
use MeroTask\Support\ApiSecurity;

return static function (ApiRouter $router): void {
    $router->register(
        'GET',
        'csrf',
        static fn (ApiRequest $request): ApiResponse => ApiResponse::success([
            'token' => ApiSecurity::csrfToken(),
        ]),
        false
    );
};
