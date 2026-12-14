<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Views/helpers.php';

function dashboard_upcoming_assert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$today = new DateTimeImmutable('2026-12-14 00:00:00', new DateTimeZone('Asia/Kathmandu'));
$task = static fn (string $id, string $date, ?string $dueAt = null, string $status = 'pending'): array => [
    'id' => $id,
    'due_date' => $date,
    'due_at' => $dueAt,
    'status' => $status,
];

$zero = dashboard_upcoming_tasks([
    $task('today', '2026-12-14'),
    $task('past', '2026-12-13'),
    $task('completed', '2026-12-15', null, 'completed'),
], $today);
dashboard_upcoming_assert($zero['count'] === 0 && $zero['tasks'] === [], 'Zero upcoming tasks should be reported.');

$fewer = dashboard_upcoming_tasks([
    $task('later', '2026-12-16'),
    $task('nearer', '2026-12-15'),
    $task('today-completed', '2026-12-14', null, 'completed'),
], $today);
dashboard_upcoming_assert($fewer['count'] === 2 && array_column($fewer['tasks'], 'id') === ['nearer', 'later'], 'Fewer than four tasks should remain date ordered.');

$exactlyFour = dashboard_upcoming_tasks([
    $task('fourth', '2026-12-18'),
    $task('second', '2026-12-16'),
    $task('first', '2026-12-15'),
    $task('third', '2026-12-17'),
], $today);
dashboard_upcoming_assert($exactlyFour['count'] === 4 && count($exactlyFour['tasks']) === 4, 'Exactly four upcoming tasks should all display.');

$more = dashboard_upcoming_tasks([
    $task('later-day', '2026-12-16'),
    $task('same-day-late', '2026-12-15', '2026-12-15T15:00:00Z'),
    $task('same-day-middle', '2026-12-15', '2026-12-15T12:00:00Z'),
    $task('same-day-early', '2026-12-15', '2026-12-15T09:00:00Z'),
    $task('no-time', '2026-12-15'),
    $task('earliest-day', '2026-12-14'),
    $task('completed-future', '2026-12-15', null, 'completed'),
], $today);
dashboard_upcoming_assert($more['count'] === 5 && count($more['tasks']) === 4, 'More than four upcoming tasks should report the full total and cap displayed tasks.');
dashboard_upcoming_assert(
    array_column($more['tasks'], 'id') === ['no-time', 'same-day-early', 'same-day-middle', 'same-day-late'],
    'Future tasks should exclude today/completed rows and sort by date then available due time.'
);

echo "Dashboard upcoming task checks passed.\n";
