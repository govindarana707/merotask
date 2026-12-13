<?php

declare(strict_types=1);

date_default_timezone_set('UTC');

$projectRoot = dirname(__DIR__);

require_once $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'Timezone.php';
require_once $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'helpers.php';

$nepalTimezone = new DateTimeZone('Asia/Kathmandu');
$utcNow = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$nepalNow = $utcNow->setTimezone($nepalTimezone);
$today = $nepalNow->setTime(0, 0);
$taskFactory = require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Data' . DIRECTORY_SEPARATOR . 'demo_tasks.php';
$tasks = $taskFactory($today);

$todayTasks = array_values(array_filter(
    $tasks,
    static fn (array $task): bool => $task['due_date'] === $today->format('Y-m-d')
));
$statusOrder = ['in_progress' => 0, 'pending' => 1, 'completed' => 2];
usort($todayTasks, static fn (array $first, array $second): int => $statusOrder[$first['status']] <=> $statusOrder[$second['status']]);

$overdueTasks = array_values(array_filter(
    $tasks,
    static fn (array $task): bool => $task['status'] !== 'completed' && $task['due_date'] < $today->format('Y-m-d')
));
usort($overdueTasks, static fn (array $first, array $second): int => strcmp($first['due_date'], $second['due_date']));

$upcomingTasks = array_values(array_filter(
    $tasks,
    static fn (array $task): bool => $task['status'] !== 'completed' && $task['due_date'] > $today->format('Y-m-d')
));
usort($upcomingTasks, static fn (array $first, array $second): int => strcmp($first['due_date'], $second['due_date']));

$todayTaskCount = count($todayTasks);
$completedTodayCount = count(array_filter(
    $todayTasks,
    static fn (array $task): bool => $task['status'] === 'completed'
));
$progressPercent = $todayTaskCount === 0 ? 0 : (int) round($completedTodayCount / $todayTaskCount * 100);

if ($todayTaskCount === 0) {
    $progressMessage = 'No tasks are due today.';
} elseif ($completedTodayCount === $todayTaskCount) {
    $progressMessage = 'Everything due today is complete. Nice work.';
} else {
    $progressMessage = sprintf(
        '%d of %d tasks complete. Keep moving at your pace.',
        $completedTodayCount,
        $todayTaskCount
    );
}

$summaryCards = [
    [
        'label' => 'Pending',
        'value' => count(array_filter($todayTasks, static fn (array $task): bool => $task['status'] === 'pending')),
        'caption' => 'Due today',
    ],
    [
        'label' => 'Overdue',
        'value' => count($overdueTasks),
        'caption' => 'Still incomplete',
    ],
    [
        'label' => 'Completed',
        'value' => $completedTodayCount,
        'caption' => 'Due today',
    ],
];

$hour = (int) $nepalNow->format('G');
$greeting = match (true) {
    $hour < 12 => 'Good morning',
    $hour < 17 => 'Good afternoon',
    default => 'Good evening',
};

require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'dashboard.php';
