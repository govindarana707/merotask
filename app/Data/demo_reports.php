<?php

declare(strict_types=1);

$reportTypes = [
    'daily' => ['Daily', 'Task summary for a day', 'calendar', 'Daily Productivity Report', 'Tasks, completion rate and LP summary'],
    'weekly' => ['Weekly', 'Performance for a week', 'calendar', 'Weekly Performance Report', 'Task progress, consistency and LP summary'],
    'monthly' => ['Monthly', 'Monthly productivity', 'calendar', 'Monthly Productivity Report', 'Overall performance and key insights'],
    'loyalty' => ['Loyalty Points', 'Earned, deducted and redeemed LP', 'coins', 'Loyalty Points Statement', 'Earned, deducted and redeemed points'],
    'recurring' => ['Recurring Tasks', 'Routine completion and consistency', 'repeat', 'Recurring Task Performance', 'Routine completion and consistency report'],
    'custom' => ['Custom', 'Choose a date range', 'chart', 'Custom Productivity Report', 'Task activity for your selected dates'],
];
$reports = [];
foreach (array_slice($reportTypes, 0, 5, true) as $type => $definition) {
    $start = match ($type) {
        'daily' => $today,
        'weekly' => $today->modify('monday this week'),
        'monthly' => $today->modify('first day of last month'),
        default => $today->modify('first day of this month'),
    };
    $end = match ($type) {
        'daily' => $start,
        'weekly' => $start->modify('+6 days'),
        default => $start->modify('last day of this month'),
    };
    $reports[] = [
        'type' => $type, 'title' => $definition[3], 'description' => $definition[4],
        'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d'),
        'period' => $type === 'daily' ? $start->format('M j, Y') : ($type === 'weekly' ? $start->format('M j') . ' – ' . $end->format('M j, Y') : $start->format('F Y')),
        'generated' => $utcNow->format('Y-m-d\TH:i:s\Z'),
    ];
}
return [$reportTypes, $reports];
