<?php

declare(strict_types=1);

return static function (DateTimeImmutable $today): array {
    $samples = [
        ['Study DSA (Arrays & Searching)', 'Study', 0, 'high', 20, 5, 'pending'],
        ['Morning Running (30 min)', 'Health & Fitness', 0, 'medium', 10, 2, 'completed'],
        ['Work on NATIJA Project (UI)', 'Work & Projects', 1, 'high', 25, 10, 'pending'],
        ['Review monthly expenses', 'Finance', -1, 'low', 10, 2, 'pending'],
        ['Practice PHP', 'Study', 2, 'medium', 15, 3, 'pending'],
        ['Read a chapter', 'Personal Growth', 0, 'low', 10, 2, 'completed'],
        ['Update project documentation', 'Work & Projects', -2, 'high', 20, 5, 'pending'],
        ['Organize study notes', 'Study', -1, 'medium', 15, 3, 'completed'],
        ['Plan weekly budget', 'Finance', 3, 'medium', 10, 2, 'pending'],
        ['Clean workspace', 'Household', 0, 'low', 5, 0, 'completed'],
        ['Review SQL queries', 'Study', 4, 'high', 20, 5, 'pending'],
        ['Prepare tomorrow’s plan', 'Personal', 1, 'low', 5, 0, 'pending'],
    ];
    return array_map(static function (array $sample, int $index) use ($today): array {
        [$title, $category, $offset, $priority, $reward, $penalty, $status] = $sample;
        return ['id' => 'sample-' . $index, 'title' => $title, 'category' => $category,
            'description' => '', 'due_date' => $today->modify(sprintf('%+d days', $offset))->format('Y-m-d'),
            'priority' => $priority, 'completion_reward' => $reward, 'failure_penalty' => $penalty, 'status' => $status];
    }, $samples, array_keys($samples));
};
