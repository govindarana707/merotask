<?php
$dialogId = 'task-details-' . $task['id'];
?>
<article class="task-row">
    <div class="task-row__main">
        <div class="task-row__title-line">
            <button class="task-title" type="button" data-open-dialog="<?= e($dialogId) ?>">
                <?= e($task['title']) ?>
            </button>
            <?php include __DIR__ . DIRECTORY_SEPARATOR . 'status-badge.php'; ?>
        </div>
        <p class="task-row__context"><?= e(task_time_context($task, $today)) ?></p>
    </div>

    <div class="task-row__actions">
        <?php if ($task['status'] === 'pending'): ?>
            <button class="button button--primary button--compact" type="button" data-demo-action="start" data-task-title="<?= e($task['title']) ?>">Start</button>
        <?php elseif ($task['status'] === 'in_progress'): ?>
            <button class="button button--primary button--compact" type="button" data-demo-action="complete" data-task-title="<?= e($task['title']) ?>">Complete</button>
        <?php else: ?>
            <button class="button button--secondary button--compact" type="button" data-open-dialog="<?= e($dialogId) ?>">View</button>
        <?php endif; ?>

        <div class="dropdown task-dropdown">
            <button
                class="button button--secondary button--compact task-more"
                type="button"
                aria-label="More actions for <?= e($task['title']) ?>"
                aria-expanded="false"
                aria-controls="menu-<?= e($task['id']) ?>"
                data-dropdown-trigger
            >
                More
            </button>
            <div class="dropdown-panel dropdown-panel--right" id="menu-<?= e($task['id']) ?>" hidden>
                <button class="dropdown-item" type="button" data-open-dialog="<?= e($dialogId) ?>">View details</button>
                <?php if ($task['status'] === 'pending'): ?>
                    <button class="dropdown-item" type="button" data-demo-action="edit" data-task-title="<?= e($task['title']) ?>">Edit</button>
                    <button class="dropdown-item" type="button" data-demo-action="start" data-task-title="<?= e($task['title']) ?>">Start task</button>
                <?php elseif ($task['status'] === 'in_progress'): ?>
                    <button class="dropdown-item" type="button" data-demo-action="edit" data-task-title="<?= e($task['title']) ?>">Edit</button>
                    <button class="dropdown-item" type="button" data-demo-action="complete" data-task-title="<?= e($task['title']) ?>">Mark completed</button>
                <?php else: ?>
                    <button class="dropdown-item" type="button" data-demo-action="reopen" data-task-title="<?= e($task['title']) ?>">Reopen task</button>
                <?php endif; ?>
                <button class="dropdown-item dropdown-item--danger" type="button" data-demo-action="delete" data-task-title="<?= e($task['title']) ?>">Delete</button>
            </div>
        </div>
    </div>
</article>

<?php include __DIR__ . DIRECTORY_SEPARATOR . 'task-details-dialog.php'; ?>
