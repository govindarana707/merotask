<?php
$dialogId = 'task-details-' . $task['id'];
?>
<tr id="task-<?= e($task['id']) ?>" class="task-table__row" data-task-id="<?= e($task['id']) ?>">
    <td class="task-table__number" data-column="number"><?= e($rowNumber) ?></td>
    <td class="task-table__task" data-column="task">
        <div class="task-table__title-line">
            <button class="task-title" type="button" data-open-dialog="<?= e($dialogId) ?>">
                <?= e($task['title']) ?>
            </button>
            <?php if ($task['recurrence'] !== null): ?>
                <span class="task-recurring"><?= svg_icon('repeat') ?><span><?= e($task['recurrence']) ?></span></span>
            <?php endif; ?>
            <span class="task-category-preview" data-task-category-id="<?= e($task['id']) ?>">
                <span class="task-category-preview__icon" data-task-category-icon><?= svg_icon($categoryIconsByName[$task['category']]) ?></span>
                <span data-task-category-name><?= e($task['category'] . (!empty($task['subcategory']) ? ' / ' . $task['subcategory'] : '')) ?></span>
            </span>
        </div>
        <?php $taskContext = task_time_context($task); ?>
        <?php if ($taskContext !== null): ?>
            <p class="task-table__context"><?= svg_icon('clock') ?><span><?= e($taskContext) ?></span></p>
        <?php endif; ?>
        <?php if ($task['status'] === 'suspended'): ?>
            <p class="task-table__context">No LP penalty applies.</p>
        <?php endif; ?>
    </td>
    <td class="task-table__status" data-column="status">
        <?php include __DIR__ . DIRECTORY_SEPARATOR . 'status-badge.php'; ?>
    </td>
    <td class="task-table__action" data-column="action">
        <?php if ($task['status'] === 'pending'): ?>
            <button class="button button--outline" type="button" data-demo-action="start" data-task-title="<?= e($task['title']) ?>">
                <?= svg_icon('play') ?><span>Start</span>
            </button>
        <?php elseif ($task['status'] === 'in_progress'): ?>
            <button class="button button--outline" type="button" data-demo-action="complete" data-task-title="<?= e($task['title']) ?>">
                <?= svg_icon('check') ?><span>Complete</span>
            </button>
        <?php else: ?>
            <button class="button button--neutral" type="button" data-open-dialog="<?= e($dialogId) ?>">View</button>
        <?php endif; ?>
    </td>
    <td class="task-table__overflow" data-column="more">
        <div class="dropdown task-dropdown">
            <button
                class="overflow-trigger"
                type="button"
                aria-label="More actions for <?= e($task['title']) ?>"
                aria-expanded="false"
                aria-controls="menu-<?= e($task['id']) ?>"
                data-dropdown-trigger
            >
                <?= svg_icon('more') ?>
            </button>
            <div class="dropdown-panel dropdown-panel--right" id="menu-<?= e($task['id']) ?>" hidden>
                <button class="dropdown-item" type="button" data-open-dialog="<?= e($dialogId) ?>">View details</button>
                <?php if ($task['status'] === 'pending'): ?>
                    <button class="dropdown-item" type="button" data-open-task-edit="<?= e($task['id']) ?>">Edit</button>
                    <button class="dropdown-item" type="button" data-demo-action="start" data-task-title="<?= e($task['title']) ?>">Start task</button>
                <?php elseif ($task['status'] === 'in_progress'): ?>
                    <button class="dropdown-item" type="button" data-open-task-edit="<?= e($task['id']) ?>">Edit</button>
                    <button class="dropdown-item" type="button" data-demo-action="complete" data-task-title="<?= e($task['title']) ?>">Mark completed</button>
                <?php elseif ($task['status'] === 'completed'): ?>
                    <button class="dropdown-item" type="button" data-demo-action="reopen" data-task-title="<?= e($task['title']) ?>">Reopen task</button>
                <?php endif; ?>
                <button class="dropdown-item dropdown-item--danger" type="button" data-demo-action="delete" data-task-title="<?= e($task['title']) ?>">Delete</button>
            </div>
        </div>
    </td>
</tr>
