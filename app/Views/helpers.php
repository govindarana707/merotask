<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/Support/TaskLifecycle.php';

function app_base_path(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $directory = dirname($scriptName);

    if ($directory === '.' || $directory === '/' || $directory === '\\') {
        return '';
    }

    return '/' . trim($directory, '/');
}

function app_url(string $path = ''): string
{
    $basePath = app_base_path();
    $path = ltrim($path, '/');

    if ($path === '') {
        return $basePath === '' ? '/' : $basePath . '/';
    }

    return $basePath . '/' . $path;
}

function asset_url(string $path): string
{
    return app_url('assets/' . ltrim($path, '/'));
}

function e(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function svg_icon(string $name, string $class = 'icon'): string
{
    $paths = [
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 7 9-7"/>',
        'lock' => '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>',
        'eye-off' => '<path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M2 12s4-7 10-7c2 0 4 .8 5.6 2M22 12s-4 7-10 7c-2 0-4-.8-5.6-2"/>',
        'login' => '<path d="M11 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7M3 12h12m-5-5 5 5-5 5"/>',
        'user-plus' => '<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 4 1M19 12v8m-4-4h8"/>',
        'target' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><path d="m12 12 9-9"/>',
        'gift' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13M12 8C3 8 6 1 10 4l2 4c9 0 6-7 2-4Z"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'chart' => '<path d="M4 20V10h4v10M10 20V4h4v16M16 20v-7h4v7"/>',
        'coins' => '<ellipse cx="9" cy="6" rx="6" ry="3"/><path d="M3 6v4c0 4 12 4 12 0V6M3 10v4c0 4 12 4 12 0"/><path d="M15 9c4-1 6 1 6 3v6c0 4-12 4-12 0v-1M15 15c3 1 6-1 6-3"/>',
        'eye' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'download' => '<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>',
        'whatsapp' => '<path d="M21 11.5a9 9 0 0 1-13.5 7.8L3 21l1.7-4.5A9 9 0 1 1 21 11.5Z"/><path d="m8 7 2 3-1 1c1 2 2 3 4 3l1-1 3 1c0 3-3 3-6 1S6 9 8 7Z"/>',
        'dashboard' => '<path d="m3 10 9-7 9 7"/><path d="M5 9v11h14V9"/><path d="M9 20v-6h6v6"/>',
        'shopping-bag' => '<path d="M6 8h12l1 13H5L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'tasks' => '<path d="M9 6h12M9 12h12M9 18h12"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>',
        'repeat' => '<path d="m17 2 4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15"/><path d="m7 22-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/>',
        'book-open' => '<path d="M12 7v14"/><path d="M3 18V5a2 2 0 0 1 2-2h3a4 4 0 0 1 4 4 4 4 0 0 1 4-4h3a2 2 0 0 1 2 2v13h-5a4 4 0 0 0-4 3 4 4 0 0 0-4-3H3Z"/>',
        'dumbbell' => '<path d="M6.5 6.5v11M17.5 6.5v11M3.5 9v6M20.5 9v6M6.5 12h11M3.5 12h3M17.5 12h3"/>',
        'sprout' => '<path d="M12 22V12"/><path d="M12 15c-5 0-8-3-8-8 5 0 8 3 8 8Z"/><path d="M12 11c0-5 3-8 8-8 0 5-3 8-8 8Z"/>',
        'briefcase' => '<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 12h18M10 12v2h4v-2"/>',
        'wallet' => '<path d="M4 6.5A2.5 2.5 0 0 1 6.5 4H20v16H6a3 3 0 0 1-3-3V7a.5.5 0 0 1 1-.5Z"/><path d="M3 8h17M16 13h4"/><path d="M16 13h.01"/>',
        'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10Z"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
        'layers' => '<path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 17l9 5 9-5"/>',
        'tag' => '<path d="M20.6 13.4 11 3.8A2 2 0 0 0 9.6 3H4a1 1 0 0 0-1 1v5.6A2 2 0 0 0 3.6 11l9.6 9.6a2 2 0 0 0 2.8 0l4.6-4.4a2 2 0 0 0 0-2.8Z"/><circle cx="7.5" cy="7.5" r=".5"/>',
        'edit' => '<path d="m16 4 4 4M4 20l4-.8L19 8a2.1 2.1 0 0 0-3-3L5 16l-1 4Z"/>',
        'trash' => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/>',
        'profile' => '<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
        'settings' => '<path d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.7 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.7-1l-1.7.7-1.4-2.4 1.4-1.1a7 7 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.7a8 8 0 0 1 1.7-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.7 1l1.7-.7 1.4 2.4-1.4 1.1a7 7 0 0 1 0 2Z"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'warning' => '<path d="m10.3 3.9-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.7-3.1l-8-14a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'play' => '<path d="m8 5 11 7-11 7V5Z"/>',
        'pause' => '<path d="M8 5v14M16 5v14"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'more' => '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        'more-vertical' => '<circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/>',
        'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'heart' => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21l7.78-7.55 1.06-1.06a5.5 5.5 0 0 0 0-7.78Z"/>',
    ];

    if (!isset($paths[$name])) {
        throw new InvalidArgumentException('Unknown icon: ' . $name);
    }

    return sprintf(
        '<svg class="%s" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%s</svg>',
        e($class),
        $paths[$name]
    );
}

function format_kathmandu_timestamp(?string $utcTimestamp, string $format = 'M j, g:i A'): string
{
    if ($utcTimestamp === null) {
        return 'Not recorded';
    }

    return (new DateTimeImmutable($utcTimestamp,new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone($GLOBALS['userTimezone'] ?? 'Asia/Kathmandu'))->format($format);
}

function task_due_context(string $dueDate, DateTimeImmutable $today): string
{
    $nepalTimezone = new DateTimeZone($GLOBALS['userTimezone'] ?? 'Asia/Kathmandu');
    $due = new DateTimeImmutable($dueDate . ' 00:00:00', $nepalTimezone);
    $today = $today->setTimezone($nepalTimezone)->setTime(0, 0);

    if ($due < $today) {
        $daysOverdue = $due->diff($today)->days;
        $dayLabel = $daysOverdue === 1 ? 'day' : 'days';

        return sprintf('Due %s (%d %s overdue)', $due->format('j M Y'), $daysOverdue, $dayLabel);
    }

    if ($due == $today) {
        return 'Due: ' . $due->format('j M Y');
    }

    return 'Due: ' . $due->format('j M Y');
}

function task_time_context(array $task): ?string
{
    if ($task['completed_at'] !== null) {
        return 'Completed at ' . format_kathmandu_timestamp($task['completed_at'], 'g:i A');
    }

    if ($task['first_started_at'] !== null) {
        return 'Started at ' . format_kathmandu_timestamp($task['first_started_at'], 'g:i A');
    }

    return null;
}

function task_overdue_duration(string $dueDate, DateTimeImmutable $today): string
{
    $nepalTimezone = new DateTimeZone($GLOBALS['userTimezone'] ?? 'Asia/Kathmandu');
    $due = new DateTimeImmutable($dueDate . ' 00:00:00', $nepalTimezone);
    $today = $today->setTimezone($nepalTimezone)->setTime(0, 0);
    $daysOverdue = $due->diff($today)->days;
    $dayLabel = $daysOverdue === 1 ? 'day' : 'days';

    return sprintf('(%d %s overdue)', $daysOverdue, $dayLabel);
}

function format_task_due_date(string $dueDate): string
{
    $date = new DateTimeImmutable($dueDate . ' 00:00:00', new DateTimeZone('Asia/Kathmandu'));

    return 'Due: ' . $date->format('j M Y');
}

function task_is_overdue(array $task,DateTimeImmutable $today):bool
{
    if(in_array($task['status'],['completed','suspended'],true)||\MeroTask\Support\TaskLifecycle::isMissed($task))return false;
    if(($task['due_at']??null)!==null)return new DateTimeImmutable($task['due_at'])<new DateTimeImmutable('now',new DateTimeZone('UTC'));
    $localToday=isset($task['due_timezone'])?(new DateTimeImmutable('now',new DateTimeZone($task['due_timezone'])))->format('Y-m-d'):$today->format('Y-m-d');
    return $task['due_date']<$localToday;
}

/** @return array{tasks: list<array>, count: int} */
function dashboard_upcoming_tasks(array $tasks, DateTimeImmutable $today): array
{
    $upcoming = array_values(array_filter(
        $tasks,
        static fn (array $task): bool => !\MeroTask\Support\TaskLifecycle::isMissed($task) && !in_array($task['status'],['completed','suspended'],true) && $task['due_date'] > $today->format('Y-m-d')
    ));
    usort($upcoming, static function (array $first, array $second): int {
        $dateOrder = strcmp($first['due_date'], $second['due_date']);
        if ($dateOrder !== 0) return $dateOrder;
        $firstDueAt = isset($first['due_at']) ? strtotime($first['due_at']) : null;
        $secondDueAt = isset($second['due_at']) ? strtotime($second['due_at']) : null;
        if ($firstDueAt === false) $firstDueAt = null;
        if ($secondDueAt === false) $secondDueAt = null;
        return ($firstDueAt ?? PHP_INT_MIN) <=> ($secondDueAt ?? PHP_INT_MIN);
    });

    $count = count($upcoming);
    return ['tasks' => array_slice($upcoming, 0, 4), 'count' => $count];
}
