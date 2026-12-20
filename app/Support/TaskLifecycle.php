<?php
declare(strict_types=1);
namespace MeroTask\Support;

final class TaskLifecycle
{
    public static function isMissed(array $task, ?\DateTimeImmutable $now=null): bool
    {
        if (($task['status']??null)==='missed') return true;
        if (empty($task['source_routine_id'])||in_array($task['status']??null,['completed','suspended'],true)) return false;
        $now??=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        if (($task['due_at']??null)!==null) return new \DateTimeImmutable($task['due_at'])<$now;
        return $task['due_date']<$now->setTimezone(new \DateTimeZone($task['due_timezone']??'Asia/Kathmandu'))->format('Y-m-d');
    }

    public static function missedAt(array $task): string
    {
        $deadline=($task['due_at']??null)!==null ? new \DateTimeImmutable($task['due_at'])
            : (new \DateTimeImmutable($task['due_date'],new \DateTimeZone($task['due_timezone']??'Asia/Kathmandu')))->modify('+1 day');
        // Catch-up occurrences must not show a history event before they existed or were started.
        foreach (['created_at','first_started_at'] as $field) {
            if (!empty($task[$field])) {
                $recorded=new \DateTimeImmutable($task[$field]);
                if ($recorded>$deadline) $deadline=$recorded;
            }
        }
        return $deadline->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP');
    }
}
