<?php
$dialogId = 'task-details-' . $task['id'];
?>
<article class="side-task-row" id="task-<?= e($task['id']) ?>" data-task-id="<?= e($task['id']) ?>">
    <div class="side-task-row__content">
        <button class="side-task-row__title" type="button" data-open-dialog="<?= e($dialogId) ?>">
            <?= e($task['title']) ?>
        </button>
        <p class="task-category-preview task-category-preview--side" data-task-category-id="<?= e($task['id']) ?>">
            <span class="task-category-preview__icon" data-task-category-icon><?= svg_icon($categoryIconsByName[$task['category']]) ?></span>
            <span data-task-category-name><?= e($task['category'] . (!empty($task['subcategory']) ? ' / ' . $task['subcategory'] : '')) ?></span>
        </p>
        <p class="side-task-row__date">
            <?= svg_icon('calendar') ?>
            <span><?= e(format_task_due_date($task['due_date'])) ?></span>
            <?php if ($task['due_date'] < $today->format('Y-m-d')): ?>
                <span class="side-task-row__overdue"><?= e(task_overdue_duration($task['due_date'], $today)) ?></span>
            <?php endif; ?>
        </p>
    </div>

    <div class="side-task-row__actions">
        <button class="button button--outline button--side" type="button" data-demo-action="start" data-task-title="<?= e($task['title']) ?>">
            <?= svg_icon('play') ?><span>Start</span>
        </button>
        <div class="dropdown task-dropdown">
            <button
                class="overflow-trigger"
                type="button"
                aria-label="More actions for <?= e($task['title']) ?>"
                aria-expanded="false"
                aria-controls="side-menu-<?= e($task['id']) ?>"
                data-dropdown-trigger
            >
                <?= svg_icon('more') ?>
            </button>
            <div class="dropdown-panel dropdown-panel--right" id="side-menu-<?= e($task['id']) ?>" hidden>
                <button class="dropdown-item" type="button" data-open-dialog="<?= e($dialogId) ?>">View details</button>
                <button class="dropdown-item" type="button" data-open-task-edit="<?= e($task['id']) ?>">Edit</button>
                <button class="dropdown-item dropdown-item--danger" type="button" data-demo-action="delete" data-task-title="<?= e($task['title']) ?>">Delete</button>
            </div>
        </div>
    </div>
</article>

<?php include __DIR__ . DIRECTORY_SEPARATOR . 'task-details-dialog.php'; ?>
