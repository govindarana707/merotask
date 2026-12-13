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
        ?int $startedMinutesAgo = null,
        ?int $completedMinutesAgo = null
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
            'status' => $status,
            'created_at' => $createdAt,
            'first_started_at' => $startedAt,
            'completed_at' => $completedAt,
            'history' => $history,
        ];
    };

    return [
        $createTask(
            'prepare-weekly-report',
            'Prepare the weekly project report',
            'Gather the latest milestones and note any blockers before sharing the update.',
            $day(0),
            'in_progress',
            240,
            75
        ),
        $createTask(
            'pay-electricity-bill',
            'Pay the electricity bill',
            null,
            $day(0),
            'pending',
            105
        ),
        $createTask(
            'reply-to-sunita',
            'Reply to Sunita about Saturday',
            'Confirm a time for the family lunch.',
            $day(0),
            'completed',
            190,
            145,
            45
        ),
        $createTask(
            'pick-up-laundry',
            'Pick up laundry',
            'Bring the receipt from the kitchen counter.',
            $day(0),
            'pending',
            35
        ),
        $createTask(
            'send-rent-receipt',
            'Send the rent receipt to the landlord',
            null,
            $day(-3),
            'pending',
            960
        ),
        $createTask(
            'review-insurance',
            'Review the health insurance renewal',
            'Check the coverage dates and compare the renewal amount.',
            $day(-1),
            'in_progress',
            780,
            300
        ),
        $createTask(
            'plan-weekend-hike',
            'Plan the weekend hike',
            'Check the weather and share a route with the group.',
            $day(1),
            'pending',
            50
        ),
        $createTask(
            'renew-library-books',
            'Renew the library books',
            null,
            $day(4),
            'pending',
            20
        ),
    ];
};
