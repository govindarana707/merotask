<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(static function (Throwable $error): void {
    error_log('MeroTask page request failed.');
    http_response_code(500);
    echo 'Unable to load this page. Please try again.';
});

date_default_timezone_set('UTC');

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/app/Support/Performance.php';
\MeroTask\Support\Performance::start();

require_once $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'Timezone.php';
require_once $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'helpers.php';

if (in_array($_GET['page'] ?? '', ['', 'home'], true)) {
    require $projectRoot . '/app/Views/landing.php';
    exit;
}

if (in_array($_GET['page'] ?? '', ['login', 'register'], true)) {
    $isRegister = $_GET['page'] === 'register';
    if (!$isRegister) {
        require_once $projectRoot . '/app/Support/FlashNotifications.php';
        $authFlashNotification = \MeroTask\Support\FlashNotifications::take('login');
    }
    require $projectRoot . '/app/Views/auth.php';
    exit;
}

require_once $projectRoot . '/app/Support/Api.php';
require_once $projectRoot . '/app/Support/FlashNotifications.php';
$supabaseClient = require $projectRoot . '/config/supabase.php';
header('Cache-Control: no-store');
try {
    $currentUser = \MeroTask\Support\ApiSecurity::requireAuthenticatedUser($supabaseClient);
} catch (\MeroTask\Support\ApiException $error) {
    if ($error->status() === 401) {
        header('Location: ' . app_url('index.php?page=login'));
    } else {
        http_response_code($error->status());
        echo e($error->getMessage());
    }
    exit;
} catch (Throwable) {
    http_response_code(503);
    echo 'Account service is temporarily unavailable.';
    exit;
}

$features = require $projectRoot . '/config/features.php';
$applicationDataEnabled = $features['application_data'];
$automaticSyncEnabled = $applicationDataEnabled && ($features['automatic_sync'] || ($_GET['page'] ?? '') === 'loyalty-points');
$logoutToastNotificationsEnabled = true;
$page = $_GET['page'] ?? 'dashboard';
$authFlashNotification = $page === 'dashboard'
    ? \MeroTask\Support\FlashNotifications::take('dashboard')
    : null;
$dashboardDataLoading = $applicationDataEnabled && $page === 'dashboard';
// Reuse timezone preferences from this verified session. The Dashboard resolves a
// cache miss in its data request so settings do not block the initial shell.
require_once $projectRoot . '/app/Support/UserSettings.php';
$preferences = $_SESSION['_merotask_preferences'] ?? null;
$userTimezoneResolved = is_array($preferences)
    && ($preferences['user_id'] ?? null) === $currentUser->id
    && in_array($preferences['timezone'] ?? null, \MeroTask\Support\UserSettings::TIMEZONES, true);
if (!$userTimezoneResolved && $dashboardDataLoading) {
    // Keep the shell independent of preference lookups; its clock stays in a loading
    // state until the Dashboard data response supplies the verified preference.
    $userTimezone = 'Asia/Kathmandu';
} elseif (!$userTimezoneResolved) {
    try {
        $settings = (new \MeroTask\Support\UserSettings($supabaseClient, $currentUser))->get();
        $preferences = ['user_id' => $currentUser->id, 'timezone' => $settings['timezone']];
        $_SESSION['_merotask_preferences'] = $preferences;
        $userTimezoneResolved = true;
    } catch (Throwable) {
        http_response_code(503); echo 'Unable to load account preferences. Please try again.'; exit;
    }
}
$userTimezone = $userTimezoneResolved ? $preferences['timezone'] : $userTimezone;
// Auth refresh/rotation and preferences are now saved. Rendering and data reads must
// not hold the exclusive PHP session lock against other tabs or AJAX requests.
session_write_close();
$nepalTimezone = new DateTimeZone($userTimezone);
$utcNow = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$nepalNow = $utcNow->setTimezone($nepalTimezone);
$today = $nepalNow->setTime(0, 0);
$demoCategories = [];
$categoryNames = array_column($demoCategories, 'name');
$categoryIconsByName = array_column($demoCategories, 'icon', 'name');
$categoryIconsByName['Uncategorized'] = 'layers';
require_once $projectRoot . '/app/Support/Categories.php';
$needsCategories = in_array($page, ['dashboard', 'tasks', 'categories', 'recurring-tasks'], true);
if ($applicationDataEnabled && $needsCategories && !$dashboardDataLoading) try {
    $demoCategories = (new \MeroTask\Support\Categories($supabaseClient, $currentUser))->all();
    $categoryNames = array_column($demoCategories, 'name');
    $categoryIconsByName = array_column($demoCategories, 'icon', 'name') + $categoryIconsByName;
} catch (Throwable) {
    http_response_code(503);
    echo 'Unable to load your categories. Please try again.';
    exit;
}

if ($page === 'profile') { require $projectRoot . '/app/Views/profile.php'; exit; }
require_once $projectRoot.'/app/Support/Loyalty.php';
$loyaltyData = ['balance'=>0, 'earned'=>0, 'deducted'=>0, 'count'=>0, 'transactions'=>[]];
if ($applicationDataEnabled && !$dashboardDataLoading) try {
    $loyalty = new \MeroTask\Support\Loyalty($supabaseClient,$currentUser);
    if ($page === 'loyalty-points') {
        $loyaltyData = $loyalty->snapshot();
    } else {
        $loyaltyData['balance'] = $loyalty->balance();
    }
} catch (Throwable) {
    http_response_code(503);
    echo 'Unable to load your points. Please try again.';
    exit;
}

if (($_GET['page'] ?? '') === 'settings') {
    $activeNav = 'settings';
    require $projectRoot . '/app/Views/settings.php';
    exit;
}

if (($_GET['page'] ?? '') === 'tasks') {
    require_once $projectRoot . '/app/Support/Tasks.php';
    $tasks = [];
    if ($applicationDataEnabled) try {
        $tasks = (new \MeroTask\Support\Tasks($supabaseClient,$currentUser))->all();
    } catch (Throwable) {
        http_response_code(503);
        echo 'Unable to load your tasks. Please try again.';
        exit;
    }
    $activeNav = 'tasks';
    require $projectRoot . '/app/Views/tasks.php';
    exit;
}

if (($_GET['page'] ?? '') === 'reports') {
    require_once $projectRoot.'/app/Support/Reports.php';
    $reportData = [];
    if ($applicationDataEnabled) try{$reportData=(new \MeroTask\Support\Reports($supabaseClient,$currentUser))->all();}
    catch(Throwable){http_response_code(503);echo 'Unable to load reports. Please try again.';exit;}
    $activeNav = 'reports';
    require $projectRoot . '/app/Views/reports.php';
    exit;
}

if (($_GET['page'] ?? '') === 'loyalty-points') {
    $activeNav = 'loyalty-points';
    require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'loyalty-points.php';
    exit;
}

if (($_GET['page'] ?? '') === 'shop') {
    require_once $projectRoot.'/app/Support/Shop.php';
    $shopData = ['rewards'=>[], 'redemptions'=>[]];
    if ($applicationDataEnabled) try {$shopData=(new \MeroTask\Support\Shop($supabaseClient,$currentUser))->snapshot();}
    catch(Throwable){http_response_code(503);echo 'Unable to load rewards. Please try again.';exit;}
    $activeNav = 'shop';
    require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'shop.php';
    exit;
}

if (($_GET['page'] ?? '') === 'categories') {
    $activeNav = 'categories';
    require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'categories.php';
    exit;
}

if (($_GET['page'] ?? '') === 'recurring-tasks') {
    $activeNav = 'recurring-tasks';
    require_once $projectRoot.'/app/Support/Recurring.php';
    $recurringTasks = [];
    if ($applicationDataEnabled) try {$recurringTasks=(new \MeroTask\Support\Recurring($supabaseClient,$currentUser))->all();}
    catch(Throwable){http_response_code(503);echo 'Unable to load routines. Please try again.';exit;}
    require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'recurring-tasks.php';
    exit;
}

if ($dashboardDataLoading) {
    $activeNav = 'dashboard';
    $hour = $userTimezoneResolved ? (int) $nepalNow->format('G') : null;
    $greeting = $hour === null ? 'Welcome' : match (true) {
        $hour < 12 => 'Good morning',
        $hour < 17 => 'Good afternoon',
        default => 'Good evening',
    };
    require $projectRoot . '/app/Views/dashboard.php';
    exit;
}

require_once $projectRoot . '/app/Support/Tasks.php';
$tasks = [];
if ($applicationDataEnabled) try {
    $tasks = (new \MeroTask\Support\Tasks($supabaseClient, $currentUser))->all();
} catch (Throwable) {
    http_response_code(503);
    echo 'Unable to load your tasks. Please try again.';
    exit;
}
$categoryIconsByName['Uncategorized'] = 'layers';

$todayTasks = array_values(array_filter(
    $tasks,
    static fn (array $task): bool => $task['status'] !== 'missed' && $task['due_date'] === $today->format('Y-m-d')
));
$statusOrder = ['in_progress' => 0, 'pending' => 1, 'completed' => 2, 'suspended' => 3];
usort($todayTasks, static fn (array $first, array $second): int => $statusOrder[$first['status']] <=> $statusOrder[$second['status']]);

$overdueTasks = array_values(array_filter(
    $tasks,
    static fn (array $task): bool => task_is_overdue($task,$today)
));
usort($overdueTasks, static fn (array $first, array $second): int => strcmp($first['due_date'], $second['due_date']));

$upcomingResult = dashboard_upcoming_tasks($tasks, $today);
$upcomingTasks = $upcomingResult['tasks'];
$upcomingTaskCount = $upcomingResult['count'];

$todayTaskCount = count($todayTasks);
$todayProgressTaskCount = count(array_filter($todayTasks, static fn ($task): bool => $task['status'] !== 'suspended'));
$completedTodayCount = count(array_filter(
    $todayTasks,
    static fn (array $task): bool => $task['status'] === 'completed'
));
$progressPercent = $todayProgressTaskCount === 0 ? 0 : (int) round($completedTodayCount / $todayProgressTaskCount * 100);

$summaryCards = [
    [
        'key' => 'pending',
        'label' => 'Pending',
        'value' => count(array_filter($todayTasks, static fn (array $task): bool => $task['status'] === 'pending')),
        'icon' => 'clock',
    ],
    [
        'key' => 'overdue',
        'label' => 'Overdue',
        'value' => count($overdueTasks),
        'icon' => 'warning',
    ],
    [
        'key' => 'completed',
        'label' => 'Completed',
        'value' => $completedTodayCount,
        'icon' => 'check-circle',
    ],
];

$hour = (int) $nepalNow->format('G');
$greeting = match (true) {
    $hour < 12 => 'Good morning',
    $hour < 17 => 'Good afternoon',
    default => 'Good evening',
};

require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'dashboard.php';
