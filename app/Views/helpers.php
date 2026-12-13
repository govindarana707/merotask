<?php

declare(strict_types=1);

function e(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_kathmandu_timestamp(?string $utcTimestamp, string $format = 'M j, g:i A'): string
{
    if ($utcTimestamp === null) {
        return 'Not recorded';
    }

    return App\Support\Timezone::toKathmandu($utcTimestamp)->format($format);
}

function task_due_context(string $dueDate, DateTimeImmutable $today): string
{
    $nepalTimezone = new DateTimeZone('Asia/Kathmandu');
    $due = new DateTimeImmutable($dueDate . ' 00:00:00', $nepalTimezone);
    $today = $today->setTimezone($nepalTimezone)->setTime(0, 0);

    if ($due < $today) {
        $daysOverdue = $due->diff($today)->days;
        $dayLabel = $daysOverdue === 1 ? 'day' : 'days';

        return sprintf('Due %s · %d %s overdue', $due->format('M j'), $daysOverdue, $dayLabel);
    }

    if ($due == $today) {
        return 'Due today';
    }

    if ($due == $today->modify('+1 day')) {
        return 'Due tomorrow';
    }

    return 'Due ' . $due->format('D, M j');
}

function task_time_context(array $task, DateTimeImmutable $today): string
{
    $dueContext = task_due_context($task['due_date'], $today);

    if ($task['completed_at'] !== null) {
        return 'Completed ' . format_kathmandu_timestamp($task['completed_at'], 'g:i A') . ' · ' . $dueContext;
    }

    if ($task['first_started_at'] !== null) {
        return 'Started ' . format_kathmandu_timestamp($task['first_started_at'], 'g:i A') . ' · ' . $dueContext;
    }

    return $dueContext;
}
