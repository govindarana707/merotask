<dialog class="task-dialog" id="task-details-<?= e($task['id']) ?>" aria-labelledby="task-details-title-<?= e($task['id']) ?>">
    <div class="task-dialog__header">
        <div>
            <p class="eyebrow">Task details · Demo</p>
            <h2 class="task-dialog__title" id="task-details-title-<?= e($task['id']) ?>"><?= e($task['title']) ?></h2>
        </div>
        <form method="dialog">
            <button class="button button--secondary button--compact" type="submit">Close</button>
        </form>
    </div>

    <div class="task-dialog__body">
        <div class="task-dialog__status">
            <?php include __DIR__ . DIRECTORY_SEPARATOR . 'status-badge.php'; ?>
            <span class="task-dialog__due"><?= e(task_due_context($task['due_date'], $today)) ?></span>
            <?php if ($task['status'] === 'suspended'): ?><span class="task-dialog__due">No LP penalty applies.</span><?php endif; ?>
            <span class="task-category-preview" data-task-category-id="<?= e($task['id']) ?>">
                <span class="task-category-preview__icon" data-task-category-icon><?= svg_icon($categoryIconsByName[$task['category']]) ?></span>
                <span data-task-category-name><?= e($task['category'] . (!empty($task['subcategory']) ? ' / ' . $task['subcategory'] : '')) ?></span>
            </span>
        </div>

        <section class="task-dialog__section" aria-labelledby="task-description-heading-<?= e($task['id']) ?>">
            <h3 id="task-description-heading-<?= e($task['id']) ?>">Description</h3>
            <?php if ($task['description'] !== null): ?>
                <p class="task-dialog__description"><?= nl2br(e($task['description']), false) ?></p>
            <?php else: ?>
                <p class="task-dialog__description task-dialog__description--muted">No description provided.</p>
            <?php endif; ?>
        </section>

        <dl class="task-facts">
            <div>
                <dt>Created</dt>
                <dd><?= e(format_kathmandu_timestamp($task['created_at'])) ?></dd>
            </div>
            <div>
                <dt>First started</dt>
                <dd><?= e(format_kathmandu_timestamp($task['first_started_at'])) ?></dd>
            </div>
            <div>
                <dt>Completed</dt>
                <dd><?= e(format_kathmandu_timestamp($task['completed_at'])) ?></dd>
            </div>
        </dl>

        <section class="task-dialog__section" aria-labelledby="task-history-heading-<?= e($task['id']) ?>">
            <h3 id="task-history-heading-<?= e($task['id']) ?>">Status history</h3>
            <ol class="history-list">
                <?php foreach ($task['history'] as $historyItem): ?>
                    <li class="history-list__item">
                        <span class="history-list__status"><?= e(ucwords(str_replace('_', ' ', $historyItem['to']))) ?></span>
                        <time datetime="<?= e($historyItem['changed_at']) ?>"><?= e(format_kathmandu_timestamp($historyItem['changed_at'])) ?></time>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>

    <p class="task-dialog__note">Demo content only. Details are not connected to saved tasks.</p>
</dialog>
