<?php
declare(strict_types=1);

namespace MeroTask\Support;

require_once __DIR__ . '/Api.php';
require_once __DIR__ . '/TaskLifecycle.php';

final class Tasks
{
    public function __construct(private readonly SupabaseHttpClient $client, private readonly AuthenticatedUser $user) {}

    private function mutate(string $method, ?array $body, array $query = []): void
    {
        $tokens = $_SESSION['_merotask_tokens'] ?? null;
        if (!$tokens instanceof SessionTokens) throw ApiSecurity::authenticationRequired();
        try {
            $result = $this->client->request($method,'/rest/v1/tasks',$body,$tokens->accessToken(),['user_id'=>'eq.'.$this->user->id]+$query)->data;
            if (!is_array($result) || count($result) !== 1) throw new ApiException('Task changed or is unavailable. Reload and try again.','TASK_CONFLICT',409);
        } catch (SupabaseException $error) {
            if ($error->httpStatus===400) throw new ApiException('Task is no longer actionable. Refresh and try again.','TASK_CONFLICT',409);
            throw new ApiException('Unable to save the task. Please try again.','TASK_UNAVAILABLE',503);
        }
    }

    private function existing(array $input): array
    {
        if (!Uuid::isValid($input['id'] ?? null)) throw ApiException::validation(['id'=>'Invalid task.']);
        foreach ($this->all() as $task) {
            if ($task['id'] === $input['id']) {
                if (($input['revision'] ?? null) !== $task['revision']) throw new ApiException('Task changed. Reload and try again.','TASK_CONFLICT',409);
                return $task;
            }
        }
        throw new ApiException('Task not found.','TASK_NOT_FOUND',404);
    }

    public function save(array $input): array
    {
        require_once __DIR__.'/Categories.php';
        $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
        $description = $input['description'] ?? '';
        $date = is_string($input['due_date'] ?? null) ? $input['due_date'] : '';
        $parsed = preg_match('/\A\d{4}-\d{2}-\d{2}\z/D',$date) === 1 ? \DateTimeImmutable::createFromFormat('!Y-m-d',$date) : false;
        $priority = $input['priority'] ?? 'medium';
        if (preg_match('/\A.{1,200}\z/usD',$title)!==1 || !is_string($description) || preg_match('/\A.{0,10000}\z/usD',$description)!==1
            || !$parsed || $parsed->format('Y-m-d') !== $date || !in_array($priority,['low','medium','high'],true)) {
            throw ApiException::validation(['task'=>'Enter a title, valid due date, priority and description up to 10,000 characters.']);
        }
        $body = ['title'=>$title,'description'=>$description === '' ? null : $description,'due_date'=>$date,'priority'=>$priority,'category_id'=>null];
        foreach (['completion_reward','failure_penalty'] as $field) {
            $value = filter_var($input[$field] ?? 0,FILTER_VALIDATE_INT);
            if ($value === false || $value < 0 || $value > 10000000) throw ApiException::validation([$field=>'Enter whole LP from 0 to 10,000,000.']);
            $body[$field]=$value;
        }
        $category = $input['category'] ?? 'Uncategorized';
        if ($category !== '' && $category !== 'Uncategorized') {
            foreach ((new Categories($this->client,$this->user))->all() as $row) {
                if ($row['name'] === $category) $body['category_id']=$row['id'];
            }
            if ($body['category_id'] === null) throw ApiException::validation(['category'=>'Choose one of your saved categories.']);
        }
        $task=($input['id']??null)!==null ? $this->existing($input) : null;
        if (($task['status']??null)==='suspended') throw new ApiException('Suspended habits are kept in history and cannot be edited.','HABIT_SUSPENDED',409);
        if ($task!==null&&TaskLifecycle::isMissed($task)) throw new ApiException('Missed habits are kept in history and cannot be edited.','HABIT_MISSED',409);
        // Older callers omit subcategory_id. Preserve it on same-parent edits, clear on parent changes.
        $subcategory=array_key_exists('subcategory_id',$input) ? $input['subcategory_id']
            : (($task['category_id']??null)===$body['category_id'] ? ($task['subcategory_id']??null) : null);
        if ($subcategory==='') $subcategory=null;
        $body['subcategory_id']=null;
        if ($subcategory!==null) {
            if (!Uuid::isValid($subcategory)||$body['category_id']===null) throw ApiException::validation(['subcategory_id'=>'Choose a subcategory belonging to the selected category.']);
            require_once __DIR__.'/Subcategories.php';
            foreach ((new Subcategories($this->client,$this->user))->all() as $child) {
                if ($child['id']===$subcategory && $child['category_id']===$body['category_id']) $body['subcategory_id']=$child['id'];
            }
            if ($body['subcategory_id']===null) throw ApiException::validation(['subcategory_id'=>'Choose one of your subcategories under the selected category.']);
        }
        if ($task!==null) {
            $body['revision']=$task['revision']+1;
            $this->mutate('PATCH',$body,['id'=>'eq.'.$task['id'],'revision'=>'eq.'.$task['revision']]);
        } else {
            $body['user_id']=$this->user->id;
            $this->mutate('POST',$body);
        }
        return $this->all();
    }

    public function status(array $input): array
    {
        $task=$this->existing($input);
        $status=$input['status'] ?? null;
        if ($task['status']==='suspended') throw new ApiException('This habit was suspended during a break.','HABIT_SUSPENDED',409);
        if (TaskLifecycle::isMissed($task)) throw new ApiException('This habit was missed and cannot be completed or reopened.','HABIT_MISSED',409);
        if (!in_array($status,['pending','in_progress','completed'],true)) throw ApiException::validation(['status'=>'Invalid task status.']);
        if ($task['status'] !== $status) {
            $now=gmdate('Y-m-d\TH:i:s\Z');
            $this->mutate('PATCH',['status'=>$status,'revision'=>$task['revision']+1,
                'first_started_at'=>$task['first_started_at'] ?? ($status === 'in_progress' ? $now : null),
                'completed_at'=>$status === 'completed' ? $now : null],['id'=>'eq.'.$task['id'],'revision'=>'eq.'.$task['revision']]);
        }
        return $this->all();
    }

    public function delete(array $input): array
    {
        $task=$this->existing($input);
        $this->mutate('DELETE',null,['id'=>'eq.'.$task['id'],'revision'=>'eq.'.$task['revision']]);
        return $this->all();
    }

    public function all(): array
    {
        $tokens = $_SESSION['_merotask_tokens'] ?? null;
        if (!$tokens instanceof SessionTokens) throw ApiSecurity::authenticationRequired();
        $tasks = [];
        $offset = 0;
        do {
            $batch = $this->client->request('GET', '/rest/v1/tasks', accessToken: $tokens->accessToken(), query: [
                'select' => 'id,title,description,due_date,due_at,due_timezone,source_routine_id,scheduled_date,recurrence_label,status,created_at,first_started_at,completed_at,category_id,subcategory_id,break_id,priority,completion_reward,failure_penalty,revision,categories(name,icon),subcategories(name),break_periods(starts_at)',
                'user_id' => 'eq.' . $this->user->id, 'order' => 'created_at.asc,id.asc', 'limit' => 1000, 'offset' => $offset,
            ])->data;
            if (!is_array($batch) || !array_is_list($batch)) throw new SupabaseException('INVALID_RESPONSE');
            foreach ($batch as $task) {
                if (!is_array($task) || !Uuid::isValid($task['id'] ?? null)) throw new SupabaseException('INVALID_RESPONSE');
                $task['category'] = $task['categories']['name'] ?? 'Uncategorized';
                $task['subcategory'] = $task['subcategories']['name'] ?? null;
                $task['recurrence'] = $task['recurrence_label'];
                $task['history'] = [['from' => null, 'to' => 'pending', 'changed_at' => $task['created_at']]];
                if ($task['first_started_at'] !== null) $task['history'][] = ['from' => 'pending', 'to' => 'in_progress', 'changed_at' => $task['first_started_at']];
                if ($task['completed_at'] !== null) $task['history'][] = ['from' => null, 'to' => 'completed', 'changed_at' => $task['completed_at']];
                if ($task['status']==='suspended') {
                    $at=new \DateTimeImmutable($task['break_periods']['starts_at']??$task['created_at']);
                    foreach(['created_at','first_started_at'] as $field)if(!empty($task[$field])&&new \DateTimeImmutable($task[$field])>$at)$at=new \DateTimeImmutable($task[$field]);
                    $task['history'][]=['from'=>$task['first_started_at']===null?'pending':'in_progress','to'=>'suspended','changed_at'=>$at->format('Y-m-d\TH:i:s.uP')];
                }
                if (TaskLifecycle::isMissed($task)) {
                    $task['history'][]=['from'=>$task['first_started_at']===null?'pending':'in_progress','to'=>'missed','changed_at'=>TaskLifecycle::missedAt($task)];
                    $task['status']='missed';
                }
                $tasks[] = $task;
            }
            $offset += count($batch);
        } while (count($batch) === 1000);
        return $tasks;
    }
}
