<?php

declare(strict_types=1);

use MeroTask\Support\ApiRequest;
use MeroTask\Support\ApiResponse;
use MeroTask\Support\ApiRouter;
use MeroTask\Support\ApiSecurity;

return static function (ApiRouter $router): void {
    require_once dirname(__DIR__) . '/Support/Auth.php';
    foreach (['login', 'register', 'logout'] as $action) {
        $router->register('POST', 'auth/' . $action, static function (ApiRequest $request) use ($action): ApiResponse {
            $auth = new \MeroTask\Support\Auth(require dirname(__DIR__, 2) . '/config/supabase.php');
            $data = $action === 'logout' ? $auth->logout() : $auth->submit($request->body, $action === 'register');
            return ApiResponse::success($data, !empty($data['confirmation_required'])
                ? 'Check your email to confirm your account, then sign in.' : 'Account request completed.');
        }, false);
    }
    $router->register(
        'GET',
        'csrf',
        static fn (ApiRequest $request): ApiResponse => ApiResponse::success([
            'token' => ApiSecurity::csrfToken(),
        ]),
        false
    );
};
