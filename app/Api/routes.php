<?php

declare(strict_types=1);

use MeroTask\Support\ApiRequest;
use MeroTask\Support\ApiResponse;
use MeroTask\Support\ApiRouter;
use MeroTask\Support\ApiSecurity;
use MeroTask\Support\SupabaseHttpClient;
use MeroTask\Support\SupabaseException;

return static function (ApiRouter $router, ?SupabaseHttpClient $supabase = null): void {
    $client = static function () use (&$supabase): SupabaseHttpClient {
        $supabase ??= require dirname(__DIR__, 2) . '/config/supabase.php';
        return $supabase;
    };
    require_once dirname(__DIR__) . '/Support/Auth.php';
    require_once dirname(__DIR__) . '/Support/FlashNotifications.php';
    foreach (['login', 'register', 'logout'] as $action) {
        $router->register('POST', 'auth/' . $action, static function (ApiRequest $request) use ($action, $client): ApiResponse {
            $auth = new \MeroTask\Support\Auth($client());
            $data = $action === 'logout' ? $auth->logout() : $auth->submit($request->body, $action === 'register');
            if ($action === 'login' && !empty($data['authenticated'])) {
                \MeroTask\Support\FlashNotifications::put('login_success');
            } elseif ($action === 'logout') {
                \MeroTask\Support\FlashNotifications::put('logout_success');
            }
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

    $router->register('POST', 'profile/save', static function (ApiRequest $request) use ($client): ApiResponse {
        require_once dirname(__DIR__).'/Support/Profile.php';
        return ApiResponse::success((new \MeroTask\Support\Profile($client(), $request->user()))->save($request->body), 'Profile saved.');
    });
    $router->register('POST', 'profile/password', static function (ApiRequest $request) use ($client): ApiResponse {
        require_once dirname(__DIR__).'/Support/Profile.php';
        return ApiResponse::success((new \MeroTask\Support\Profile($client(), $request->user()))->password($request->body), 'Password changed.');
    });
    // Keep application data routes behind the feature flag without removing their implementations.
    $features = require dirname(__DIR__, 2) . '/config/features.php';
    if (!$features['application_data']) return;

    foreach(['create','resume'] as $operation){
        $router->register('POST','breaks/'.$operation,static function(ApiRequest $request)use($operation,$client,$features):ApiResponse{
            if(empty($features['break_mode']))throw new \MeroTask\Support\ApiException('Break Mode is not available yet.','BREAK_UNAVAILABLE',503);
            require_once dirname(__DIR__).'/Support/BreakPeriods.php';
            $service=new \MeroTask\Support\BreakPeriods($client(),$request->user());
            return ApiResponse::success($service->$operation($request->body),'Break updated.');
        });
    }

    foreach (['save','delete'] as $operation) {
        $router->register('POST','subcategories/'.$operation,static function (ApiRequest $request) use ($operation,$client): ApiResponse {
            require_once dirname(__DIR__).'/Support/Subcategories.php';
            $service=new \MeroTask\Support\Subcategories($client(),$request->user());
            return ApiResponse::success($operation==='save' ? ['subcategory'=>$service->save($request->body)] : $service->delete($request->body));
        });
    }
    $router->register('GET', 'dashboard/data', static function (ApiRequest $request) use ($client,$features): ApiResponse {
        require_once dirname(__DIR__) . '/Support/Tasks.php';
        require_once dirname(__DIR__) . '/Support/Categories.php';
        require_once dirname(__DIR__) . '/Support/Loyalty.php';
        require_once dirname(__DIR__) . '/Support/UserSettings.php';
        require_once dirname(__DIR__, 2) . '/app/Views/helpers.php';

        $user = $request->user();
        $supabaseClient = $client();
        $preferences = $_SESSION['_merotask_preferences'] ?? null;
        $timezoneCached = is_array($preferences) && ($preferences['user_id'] ?? null) === $user->id
            && in_array($preferences['timezone'] ?? null, \MeroTask\Support\UserSettings::TIMEZONES, true);
        try {
            $tasks = (new \MeroTask\Support\Tasks($supabaseClient, $user))->all();
            $categories = (new \MeroTask\Support\Categories($supabaseClient, $user))->all(true);
            $balance = (new \MeroTask\Support\Loyalty($supabaseClient, $user))->balance();
            $timezone = $timezoneCached
                ? $preferences['timezone']
                : (new \MeroTask\Support\UserSettings($supabaseClient, $user))->get()['timezone'];
        } catch (SupabaseException) {
            throw new \MeroTask\Support\ApiException(
                'Unable to load dashboard data. Please try again.',
                'DASHBOARD_UNAVAILABLE',
                503
            );
        }

        $dashboardBreaks=[];$dashboardBreakError=false;
        if(!empty($features['break_mode'])){
            require_once dirname(__DIR__).'/Support/BreakPeriods.php';
            try{$dashboardBreaks=(new \MeroTask\Support\BreakPeriods($supabaseClient,$user))->dashboard();}
            catch(\MeroTask\Support\ApiException){$dashboardBreakError=true;}
        }

        // Reopen only after upstream reads finish. Confirm logout/session invalidation won any race,
        // and persist a newly fetched timezone without holding the PHP lock during network work.
        \MeroTask\Support\SessionSecurity::start();
        try {
            $sessionUser = \MeroTask\Support\ApiSecurity::requireAuthenticatedUser($supabaseClient);
            if ($sessionUser->id !== $user->id) throw \MeroTask\Support\ApiSecurity::authenticationRequired();
            if (!$timezoneCached) {
                $_SESSION['_merotask_preferences'] = ['user_id' => $user->id, 'timezone' => $timezone];
            }
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        }

        $GLOBALS['userTimezone'] = $timezone;
        $userTimezone = $timezone;
        $demoCategories = $categories;
        $categoryIconsByName = array_column($categories, 'icon', 'name');
        $categoryIconsByName['Uncategorized'] = 'layers';
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone($timezone))->setTime(0, 0);
        $todayTasks = array_values(array_filter(
            $tasks,
            static fn (array $task): bool => $task['status'] !== 'missed' && $task['due_date'] === $today->format('Y-m-d')
        ));
        $statusOrder = ['in_progress' => 0, 'pending' => 1, 'completed' => 2, 'suspended' => 3];
        usort($todayTasks, static fn (array $first, array $second): int => $statusOrder[$first['status']] <=> $statusOrder[$second['status']]);
        $overdueTasks = array_values(array_filter($tasks, static fn (array $task): bool => task_is_overdue($task, $today)));
        usort($overdueTasks, static fn (array $first, array $second): int => strcmp($first['due_date'], $second['due_date']));
        $upcomingResult = dashboard_upcoming_tasks($tasks, $today);
        $upcomingTasks = $upcomingResult['tasks'];
        $upcomingTaskCount = $upcomingResult['count'];
        $todayTaskCount = count($todayTasks);
        $todayProgressTaskCount = count(array_filter($todayTasks, static fn ($task): bool => $task['status'] !== 'suspended'));
        $completedTodayCount = count(array_filter($todayTasks, static fn (array $task): bool => $task['status'] === 'completed'));
        $progressPercent = $todayProgressTaskCount === 0 ? 0 : (int) round($completedTodayCount / $todayProgressTaskCount * 100);
        $summaryCards = [
            ['key'=>'pending','label'=>'Pending','value'=>count(array_filter($todayTasks, static fn (array $task): bool => $task['status'] === 'pending')),'icon'=>'clock'],
            ['key'=>'overdue','label'=>'Overdue','value'=>count($overdueTasks),'icon'=>'warning'],
            ['key'=>'completed','label'=>'Completed','value'=>$completedTodayCount,'icon'=>'check-circle'],
        ];
        ob_start();
        require dirname(__DIR__, 2) . '/app/Views/partials/dashboard-data.php';
        $html = ob_get_clean();
        if (!is_string($html)) throw new \RuntimeException('Unable to render dashboard data.');
        return ApiResponse::success([
            'html' => $html,
            'tasks' => $tasks,
            'categories' => $categories,
            'balance' => $balance,
            'timezone' => $timezone,
        ]);
    });

    require_once dirname(__DIR__).'/Support/TaskImport.php';
    $router->register('POST','task-import/preview',static function(ApiRequest $request) use ($client):ApiResponse {
        return ApiResponse::success((new \MeroTask\Support\TaskImport($client(),$request->user()))->preview($request->files['file']??[]));
    }, true, true);
    $router->register('POST','task-import/confirm',static function(ApiRequest $request) use ($client):ApiResponse {
        return ApiResponse::success((new \MeroTask\Support\TaskImport($client(),$request->user()))->confirm($request->body));
    }, true, true);
    require_once dirname(__DIR__).'/Support/Reports.php';
    $router->register('POST','reports/generate',static function(ApiRequest $request) use ($client):ApiResponse {
        $reports=new \MeroTask\Support\Reports($client(),$request->user());
        return ApiResponse::success(['report'=>$reports->generate($request->body)]);
    });
    require_once dirname(__DIR__).'/Support/Shop.php';
    foreach(['list','save','archive','redeem','use'] as $operation) {
        $router->register($operation==='list'?'GET':'POST','shop/'.$operation,static function(ApiRequest $request)use($operation,$client):ApiResponse {
            $shop=new \MeroTask\Support\Shop($client(),$request->user());
            $data=match($operation){'list'=>$shop->snapshot(),'save'=>$shop->save($request->body,$request->files),'archive'=>$shop->archive($request->body),'redeem'=>$shop->redeem($request->body),'use'=>$shop->useReward($request->body)};
            if($operation!=='list')$data['snapshot']=$shop->snapshot();
            return ApiResponse::success($data);
        });
    }
    require_once dirname(__DIR__).'/Support/Recurring.php';
    foreach(['list','save','toggle','delete','sync'] as $operation) {
        $router->register($operation==='list'?'GET':'POST','recurring/'.$operation,static function(ApiRequest $request)use($operation,$client):ApiResponse {
            $recurring=new \MeroTask\Support\Recurring($client(),$request->user());
            if($operation==='sync') {
                $generated=$recurring->sync();
                // Catch up penalties only after due occurrences exist, before Dashboard reads the balance.
                (new \MeroTask\Support\Loyalty($client(),$request->user()))->sync();
                return ApiResponse::success(['generated'=>$generated]);
            }
            return ApiResponse::success(['routines'=>$operation==='list'?$recurring->all():$recurring->$operation($request->body)]);
        });
    }
    require_once dirname(__DIR__).'/Support/Loyalty.php';
    $router->register('POST','loyalty/sync',static function(ApiRequest $request) use ($client):ApiResponse {
        $generated=(new \MeroTask\Support\Recurring($client(),$request->user()))->sync();
        return ApiResponse::success((new \MeroTask\Support\Loyalty($client(),$request->user()))->snapshot(true)+['generated'=>$generated]);
    });
    require_once dirname(__DIR__) . '/Support/Tasks.php';
    foreach (['list','save','status','delete'] as $operation) {
        $router->register($operation === 'list' ? 'GET' : 'POST','tasks/'.$operation,static function (ApiRequest $request) use ($operation,$client): ApiResponse {
            $tasks = new \MeroTask\Support\Tasks($client(),$request->user());
            return ApiResponse::success(['tasks'=>$operation === 'list' ? $tasks->all() : $tasks->$operation($request->body)]);
        });
    }
    require_once dirname(__DIR__) . '/Support/Categories.php';
    foreach (['list', 'save', 'delete'] as $operation) {
        $router->register($operation === 'list' ? 'GET' : 'POST', 'categories/' . $operation,
            static function (ApiRequest $request) use ($operation,$client): ApiResponse {
                $categories = new \MeroTask\Support\Categories($client(), $request->user());
                return ApiResponse::success(['categories' => match ($operation) {
                    'list' => $categories->all(), 'save' => $categories->save($request->body), 'delete' => $categories->delete($request->body),
                }]);
            });
    }
};
