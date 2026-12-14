<?php

declare(strict_types=1);

use MeroTask\Support\ApiRequest;
use MeroTask\Support\ApiResponse;
use MeroTask\Support\ApiRouter;
use MeroTask\Support\ApiSecurity;

return static function (ApiRouter $router): void {
    require_once dirname(__DIR__).'/Support/TaskImport.php';
    $router->register('POST','task-import/preview',static function(ApiRequest $request):ApiResponse {
        return ApiResponse::success((new \MeroTask\Support\TaskImport(require dirname(__DIR__,2).'/config/supabase.php',$request->user()))->preview($request->files['file']??[]));
    });
    $router->register('POST','task-import/confirm',static function(ApiRequest $request):ApiResponse {
        return ApiResponse::success((new \MeroTask\Support\TaskImport(require dirname(__DIR__,2).'/config/supabase.php',$request->user()))->confirm($request->body));
    });
    require_once dirname(__DIR__).'/Support/Reports.php';
    $router->register('POST','reports/generate',static function(ApiRequest $request):ApiResponse {
        $reports=new \MeroTask\Support\Reports(require dirname(__DIR__,2).'/config/supabase.php',$request->user());
        return ApiResponse::success(['report'=>$reports->generate($request->body)]);
    });
    require_once dirname(__DIR__).'/Support/Shop.php';
    foreach(['list','save','archive','redeem','use'] as $operation) {
        $router->register($operation==='list'?'GET':'POST','shop/'.$operation,static function(ApiRequest $request)use($operation):ApiResponse {
            $shop=new \MeroTask\Support\Shop(require dirname(__DIR__,2).'/config/supabase.php',$request->user());
            return ApiResponse::success(match($operation){'list'=>$shop->snapshot(),'save'=>$shop->save($request->body,$request->files),'archive'=>$shop->archive($request->body),'redeem'=>$shop->redeem($request->body),'use'=>$shop->useReward($request->body)});
        });
    }
    require_once dirname(__DIR__).'/Support/Recurring.php';
    foreach(['list','save','toggle','delete','sync'] as $operation) {
        $router->register($operation==='list'?'GET':'POST','recurring/'.$operation,static function(ApiRequest $request)use($operation):ApiResponse {
            $recurring=new \MeroTask\Support\Recurring(require dirname(__DIR__,2).'/config/supabase.php',$request->user());
            if($operation==='sync')return ApiResponse::success(['generated'=>$recurring->sync()]);
            return ApiResponse::success(['routines'=>$operation==='list'?$recurring->all():$recurring->$operation($request->body)]);
        });
    }
    require_once dirname(__DIR__).'/Support/Loyalty.php';
    $router->register('POST','loyalty/sync',static function(ApiRequest $request):ApiResponse {
        return ApiResponse::success((new \MeroTask\Support\Loyalty(require dirname(__DIR__,2).'/config/supabase.php',$request->user()))->snapshot(true));
    });
    require_once dirname(__DIR__) . '/Support/Tasks.php';
    foreach (['list','save','status','delete'] as $operation) {
        $router->register($operation === 'list' ? 'GET' : 'POST','tasks/'.$operation,static function (ApiRequest $request) use ($operation): ApiResponse {
            $tasks = new \MeroTask\Support\Tasks(require dirname(__DIR__,2).'/config/supabase.php',$request->user());
            return ApiResponse::success(['tasks'=>$operation === 'list' ? $tasks->all() : $tasks->$operation($request->body)]);
        });
    }
    require_once dirname(__DIR__) . '/Support/Categories.php';
    foreach (['list', 'save', 'delete'] as $operation) {
        $router->register($operation === 'list' ? 'GET' : 'POST', 'categories/' . $operation,
            static function (ApiRequest $request) use ($operation): ApiResponse {
                $categories = new \MeroTask\Support\Categories(require dirname(__DIR__, 2) . '/config/supabase.php', $request->user());
                return ApiResponse::success(['categories' => match ($operation) {
                    'list' => $categories->all(), 'save' => $categories->save($request->body), 'delete' => $categories->delete($request->body),
                }]);
            });
    }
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
