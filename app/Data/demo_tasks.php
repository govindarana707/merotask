<?php

declare(strict_types=1);

return static function (DateTimeImmutable $today): array {
    $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $day = static fn (int $offset): string => $today->modify(sprintf('%+d days', $offset))->format('Y-m-d');
    $timestamp = static fn (int $minutesAgo): string => $nowUtc
        ->modify(sprintf('-%d minutes', $minutesAgo))
        ->format('Y-m-d H:i:s');

    $createTask = static function (
        string $id,
        string $title,
        ?string $description,
        string $dueDate,
        string $status,
        int $createdMinutesAgo,
        string $category,
        ?int $startedMinutesAgo = null,
        ?int $completedMinutesAgo = null,
        ?string $recurrence = null
    ) use ($timestamp): array {
        $createdAt = $timestamp($createdMinutesAgo);
        $startedAt = $startedMinutesAgo === null ? null : $timestamp($startedMinutesAgo);
        $completedAt = $completedMinutesAgo === null ? null : $timestamp($completedMinutesAgo);
        $history = [
            [
                'from' => null,
                'to' => 'pending',
                'changed_at' => $createdAt,
            ],
        ];

        if ($startedAt !== null) {
            $history[] = [
                'from' => 'pending',
                'to' => 'in_progress',
                'changed_at' => $startedAt,
            ];
        }

        if ($completedAt !== null) {
            $history[] = [
                'from' => 'in_progress',
                'to' => 'completed',
                'changed_at' => $completedAt,
            ];
        }

        return [
            'id' => $id,
            'title' => $title,
            'description' => $description,
            'due_date' => $dueDate,
            'category' => $category,
            'status' => $status,
            'created_at' => $createdAt,
            'first_started_at' => $startedAt,
            'completed_at' => $completedAt,
            'recurrence' => $recurrence,
            'history' => $history,
        ];
    };

    return [
        $createTask(
            'natija-development',
            'NATIJA development',
            'Continue the latest development work and note anything that needs follow-up.',
            $day(0),
            'in_progress',
            380,
            'Work & Projects',
            138
        ),
        $createTask(
            'study-dsa',
            'Study DSA',
            'Review one topic and solve a few practice problems.',
            $day(0),
            'pending',
            300,
            'Personal Growth'
        ),
        $createTask(
            'sanie-sync-issue',
            'SanIE sync issue fix',
            'Reproduce the sync issue and verify the fix with a clean test run.',
            $day(0),
            'pending',
            245,
            'Work & Projects'
        ),
        $createTask(
            'prepare-documentation',
            'Prepare documentation',
            'Update the setup notes and confirm that the steps are clear.',
            $day(0),
            'completed',
            360,
            'Work & Projects',
            210,
            88
        ),
        $createTask(
            'check-daily-expenses',
            'Check daily expenses',
            null,
            $day(0),
            'completed',
            420,
            'Finance',
            320,
            248
        ),
        $createTask(
            'morning-running',
            'Morning Running',
            'A short morning run before the day gets busy.',
            $day(0),
            'pending',
            45,
            'Health & Fitness',
            null,
            null,
            'Daily'
        ),
        $createTask(
            'fix-project-report-issues',
            'Fix project report issues',
            'Review the open report comments and resolve the remaining items.',
            $day(-1),
            'pending',
            1440,
            'Work & Projects'
        ),
        $createTask(
            'php-practice',
            'PHP practice',
            'Work through a focused PHP exercise.',
            $day(1),
            'pending',
            55,
            'Study'
        ),
        $createTask(
            'project-report',
            'Project report',
            'Gather notes for the next project update.',
            $day(2),
            'pending',
            40,
            'Work & Projects'
        ),
        $createTask(
            'database-optimization',
            'Database optimization',
            'Review slow queries and document possible improvements.',
            $day(3),
            'pending',
            30,
            'Work & Projects'
        ),
    ];
};
