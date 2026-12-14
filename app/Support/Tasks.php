<?php
declare(strict_types=1);

namespace MeroTask\Support;

require_once __DIR__ . '/Api.php';

final class Tasks
{
    public function __construct(private readonly SupabaseHttpClient $client, private readonly AuthenticatedUser $user) {}

    public function all(): array
    {
        $tokens = $_SESSION['_merotask_tokens'] ?? null;
        if (!$tokens instanceof SessionTokens) throw ApiSecurity::authenticationRequired();
        $tasks = [];
        $offset = 0;
        do {
            $batch = $this->client->request('GET', '/rest/v1/tasks', accessToken: $tokens->accessToken(), query: [
                'select' => 'id,title,description,due_date,status,created_at,first_started_at,completed_at,category_id,categories(name,icon)',
                'user_id' => 'eq.' . $this->user->id, 'order' => 'created_at.asc,id.asc', 'limit' => 1000, 'offset' => $offset,
            ])->data;
            if (!is_array($batch) || !array_is_list($batch)) throw new SupabaseException('INVALID_RESPONSE');
            foreach ($batch as $task) {
                if (!is_array($task) || !Uuid::isValid($task['id'] ?? null)) throw new SupabaseException('INVALID_RESPONSE');
                $task['category'] = $task['categories']['name'] ?? 'Uncategorized';
                $task['recurrence'] = null;
                $task['history'] = [['from' => null, 'to' => 'pending', 'changed_at' => $task['created_at']]];
                if ($task['first_started_at'] !== null) $task['history'][] = ['from' => 'pending', 'to' => 'in_progress', 'changed_at' => $task['first_started_at']];
                if ($task['completed_at'] !== null) $task['history'][] = ['from' => null, 'to' => 'completed', 'changed_at' => $task['completed_at']];
                $tasks[] = $task;
            }
            $offset += count($batch);
        } while (count($batch) === 1000);
        return $tasks;
    }
}
