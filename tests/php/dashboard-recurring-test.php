<?php
declare(strict_types=1);

// Focused integration check against the existing local Supabase stack, using ordinary user tokens.
require_once dirname(__DIR__, 2) . '/app/Views/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Support/Auth.php';
require_once dirname(__DIR__, 2) . '/app/Support/Schedule.php';
use MeroTask\Support\{ApiException, ApiRequest, ApiRouter, ApiSecurity, Auth, Schedule, SessionSecurity};

function recurring_dashboard_assert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

putenv('MEROTASK_ENV=local');
putenv('APP_ENV=development');
$client = require dirname(__DIR__, 2) . '/config/supabase.php';
if ($client->origin() !== 'http://127.0.0.1:59421') throw new RuntimeException('Local Supabase required.');
$auth = new Auth($client);
$email = 'dashboard-recurring-' . bin2hex(random_bytes(12)) . '@example.com';
$password = bin2hex(random_bytes(20)) . 'Aa9!';
$user = null;
$failure = null;
try {
    $auth->submit(['email' => $email, 'password' => $password, 'password_confirmation' => $password,
        'full_name' => 'Disposable Dashboard Routine Test'], true);
    $user = ApiSecurity::requireAuthenticatedUser($client);
    $tokens = $_SESSION['_merotask_tokens'];
    $localDay = new DateTimeImmutable('today', new DateTimeZone('Asia/Kathmandu'));
    $today = $localDay->format('Y-m-d');
    $yesterday = $localDay->modify('-1 day')->format('Y-m-d');
    $tomorrow = $localDay->modify('+1 day')->format('Y-m-d');
    $weekday = (int) $localDay->format('N');
    $monthDay = (int) $localDay->format('j');
    $rpc = static fn (array $body) => $client->request('POST', '/rest/v1/rpc/generate_routine', $body, $tokens->accessToken())->data;
    $seed = static function (string $name, array $options = [], bool $active = true) use ($client, $tokens, $user, $yesterday): array {
        $config = Schedule::validate($options + ['name' => $name, 'frequency' => 'daily', 'startDate' => $yesterday]);
        return $client->request('POST', '/rest/v1/routines', ['user_id' => $user->id, 'config' => $config, 'active' => $active],
            $tokens->accessToken())->data[0];
    };
    $daily = $seed('Daily rollover', ['completionReward' => 7, 'failurePenalty' => 3]);
    // Persist yesterday exactly as a prior day's visit would. Today's visit must create the next occurrence.
    recurring_dashboard_assert($rpc(['p_id' => $daily['id'], 'p_revision' => 0, 'p_dates' => [$yesterday],
        'p_through' => $yesterday, 'p_timezone' => 'Asia/Kathmandu']) === 1, 'Prior day fixture not generated.');
    $seed('Weekly due', ['frequency' => 'weekly', 'startDate' => $today, 'weekdays' => [$weekday]]);
    $seed('Weekly off', ['frequency' => 'weekly', 'startDate' => $today, 'weekdays' => [$weekday % 7 + 1]]);
    $seed('Monthly due', ['frequency' => 'monthly', 'startDate' => $today, 'monthDay' => $monthDay]);
    $seed('Monthly off', ['frequency' => 'monthly', 'startDate' => $today, 'monthDay' => $monthDay === 1 ? 2 : 1]);
    $seed('Timed due', ['startDate' => $today, 'dueTime' => '23:59']);
    $seed('Custom due', ['frequency' => 'custom', 'intervalCount' => 2, 'startDate' => $localDay->modify('-2 days')->format('Y-m-d')]);
    $seed('Custom off', ['frequency' => 'custom', 'intervalCount' => 2]);
    $seed('Future start', ['startDate' => $tomorrow]);
    $seed('Paused routine', [], false);
    $seed('Ended routine', ['endCondition' => 'on_date', 'endDate' => $yesterday]);
    $capped = $seed('Count capped', ['endCondition' => 'after_occurrences', 'occurrenceCount' => 1]);
    $rpc(['p_id' => $capped['id'], 'p_revision' => 0, 'p_dates' => [$yesterday],
        'p_through' => $yesterday, 'p_timezone' => 'Asia/Kathmandu']);

    $router = new ApiRouter($client);
    $register = require dirname(__DIR__, 2) . '/app/Api/routes.php';
    $register($router, $client);
    $request = static function (string $method, string $route, array $body = []) use ($router): array {
        SessionSecurity::start();
        $headers = $method === 'GET' ? [] : ['x-csrf-token' => ApiSecurity::csrfToken()];
        return $router->dispatch(new ApiRequest($method, $route, body: $body, headers: $headers))->payload()['data'];
    };
    $request('POST', 'tasks/save', ['title' => 'Regular today', 'due_date' => $today]);
    $before = $request('GET', 'dashboard/data');
    recurring_dashboard_assert(count(array_filter($before['tasks'], static fn ($task) => $task['source_routine_id'] === $daily['id'])) === 1,
        'Read-only dashboard unexpectedly generated occurrences.');
    try {
        $router->dispatch(new ApiRequest('POST', 'recurring/sync'));
        throw new RuntimeException('Sync accepted missing CSRF.');
    } catch (ApiException $error) {
        recurring_dashboard_assert($error->status() === 403, 'Sync did not enforce CSRF.');
    }

    // This is the same ordered pair awaited by dashboard.js on load, refresh and local-day rollover.
    $load = static function () use ($request): array {
        $sync = $request('POST', 'recurring/sync');
        return [$sync['generated'], $request('GET', 'dashboard/data')];
    };
    [$generated, $dashboard] = $load();
    recurring_dashboard_assert($generated > 0 && $dashboard['timezone'] === 'Asia/Kathmandu', 'Dashboard failed to sync with Nepal date.');
    $todayTasks = array_values(array_filter($dashboard['tasks'], static fn ($task) => $task['due_date'] === $today));
    $names = array_column($todayTasks, 'title');
    sort($names);
    recurring_dashboard_assert($names === ['Custom due', 'Daily rollover', 'Monthly due', 'Regular today', 'Timed due', 'Weekly due'],
        'Dashboard did not respect daily/weekly/monthly/custom schedules, future starts, inactive status or end conditions.');
    $todayHtml = explode('<div class="secondary-sections">', $dashboard['html'])[0];
    foreach ($todayTasks as $task) {
        recurring_dashboard_assert(str_contains($todayHtml, 'id="task-' . $task['id'] . '"'), 'Task missing from Today\'s Tasks HTML.');
    }
    $dailyTask = array_values(array_filter($todayTasks, static fn ($task) => $task['source_routine_id'] === $daily['id']))[0];
    $timedTask = array_values(array_filter($todayTasks, static fn ($task) => $task['title'] === 'Timed due'))[0];
    recurring_dashboard_assert((new DateTimeImmutable($timedTask['due_at']))->getTimestamp()
        === (new DateTimeImmutable($today . ' 23:59', new DateTimeZone('Asia/Kathmandu')))->getTimestamp(),
        'Nepal wall-clock deadline was not stored as the correct UTC instant.');
    recurring_dashboard_assert($dailyTask['scheduled_date'] === $today && $dailyTask['due_timezone'] === 'Asia/Kathmandu'
        && $dailyTask['completion_reward'] === 7 && $dailyTask['failure_penalty'] === 3 && $dailyTask['recurrence'] === 'Daily',
        'Generated occurrence lost its schedule, timezone, label or LP values.');
    $ids = array_column($dashboard['tasks'], 'id');
    for ($attempt = 0; $attempt < 2; $attempt++) {
        [$generated, $again] = $load();
        recurring_dashboard_assert($generated === 0 && array_column($again['tasks'], 'id') === $ids, 'Refresh duplicated occurrences.');
    }
    $auth->logout();
    $auth->submit(['email' => $email, 'password' => $password], false);
    [$generated, $again] = $load();
    recurring_dashboard_assert($generated === 0 && array_column($again['tasks'], 'id') === $ids, 'Repeated login duplicated occurrences.');

    $started = $request('POST', 'tasks/status', ['id' => $dailyTask['id'], 'revision' => 0, 'status' => 'in_progress']);
    $startedTask = array_values(array_filter($started['tasks'], static fn ($task) => $task['id'] === $dailyTask['id']))[0];
    recurring_dashboard_assert($startedTask['status'] === 'in_progress' && $startedTask['first_started_at'] !== null, 'Recurring Start failed.');
    $completed = $request('POST', 'tasks/status', ['id' => $dailyTask['id'], 'revision' => $startedTask['revision'], 'status' => 'completed']);
    $completedTask = array_values(array_filter($completed['tasks'], static fn ($task) => $task['id'] === $dailyTask['id']))[0];
    recurring_dashboard_assert($completedTask['completed_at'] !== null && $completedTask['first_started_at'] === $startedTask['first_started_at'],
        'Recurring Complete lost status timestamps.');
    $request('POST', 'tasks/status', ['id' => $dailyTask['id'], 'revision' => $completedTask['revision'], 'status' => 'completed']);
    $points = $request('POST', 'loyalty/sync');
    recurring_dashboard_assert($points['balance'] === 4, 'Expected one 7 LP reward and one prior-day 3 LP penalty.');
    recurring_dashboard_assert($request('POST', 'loyalty/sync')['balance'] === 4, 'Repeated sync duplicated LP.');
    [$generated, $final] = $load();
    $occurrences = array_values(array_filter($final['tasks'], static fn ($task) => $task['source_routine_id'] === $daily['id']));
    recurring_dashboard_assert($generated === 0 && count($occurrences) === 2
        && $occurrences[0]['scheduled_date'] === $yesterday && $occurrences[0]['due_date'] === $yesterday
        && $final['balance'] === 4, 'Later load changed original dates, LP or occurrence count.');
} catch (Throwable $error) {
    $failure = $error;
} finally {
    if ($user !== null) {
        $tokens = $_SESSION['_merotask_tokens'] ?? null;
        if ($tokens !== null) {
            foreach (['tasks', 'routines'] as $table) {
                $client->request('DELETE', '/rest/v1/' . $table, accessToken: $tokens->accessToken(), query: ['user_id' => 'eq.' . $user->id]);
            }
            $auth->logout();
        }
    }
}
if ($failure !== null) {
    fwrite(STDERR, 'Dashboard recurring test failed: ' . $failure->getMessage() . PHP_EOL);
    exit(1);
}
echo "Dashboard recurring passed: prior-day rollover, schedules, Nepal dates, refresh/login idempotency, Start/Complete and LP reward/penalty retries. Task/routine fixtures removed; disposable Auth/ledger history retained.\n";
