<?php $isOverdue = $task['status'] !== 'completed' && $task['due_date'] < $today->format('Y-m-d'); ?>
<tr data-task-row data-id="<?= e($task['id']) ?>">
    <td><div class="management-task-name"><input class="management-check" type="checkbox" data-complete aria-label="Toggle completion: <?= e($task['title']) ?>" <?= $task['status'] === 'completed' ? 'checked' : '' ?>><span class="management-icon" data-icon><?= svg_icon($categoryIconsByName[$task['category']]) ?></span><div><strong data-title><?= e($task['title']) ?></strong><small data-category><?= e($task['category']) ?></small></div></div></td>
    <td data-label="Due date"><span class="management-due"><?= svg_icon('calendar') ?><time data-date datetime="<?= e($task['due_date']) ?>"><?= e((new DateTimeImmutable($task['due_date']))->format('M j, Y')) ?></time></span></td>
    <td data-label="Priority"><span data-priority class="status-badge priority--<?= e($task['priority']) ?>"><?= e(ucfirst($task['priority'])) ?></span></td>
    <td data-label="LP (Reward/Penalty)"><span class="management-reward" data-reward>+<?= e($task['completion_reward']) ?> LP</span> <span class="management-penalty" data-penalty>−<?= e($task['failure_penalty']) ?> LP</span></td>
    <td data-label="Status"><span data-status class="status-badge status-badge--<?= e($isOverdue ? 'overdue' : $task['status']) ?>"><?= e($isOverdue ? 'Overdue' : ucfirst($task['status'])) ?></span></td>
    <td><div class="management-actions"><button type="button" class="overflow-trigger" data-action="edit" aria-label="Edit <?= e($task['title']) ?>"><?= svg_icon('edit') ?></button><button type="button" class="overflow-trigger management-penalty" data-action="delete" aria-label="Delete <?= e($task['title']) ?>"><?= svg_icon('trash') ?></button></div></td>
</tr>
