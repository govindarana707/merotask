<dialog class="task-dialog" id="add-task-dialog" aria-labelledby="add-task-title">
    <div class="task-dialog__header">
        <h2 class="task-dialog__title" id="add-task-title">Add Task</h2>
        <button class="button button--neutral" type="button" data-close-dialog>Cancel</button>
    </div>

    <form class="task-dialog__body add-task-form" id="add-task-form" novalidate>
        <div class="add-task-form__field">
            <label for="add-task-name">Task title</label>
            <input class="add-task-form__control" id="add-task-name" name="title" type="text" required>
        </div>

        <?php
        $categorySelectId = 'add-task-category';
        $categorySelectName = 'category';
        $categorySelectValue = '';
        include __DIR__ . DIRECTORY_SEPARATOR . 'category-select.php';
        ?>

        <?php if (in_array($activeNav ?? '', ['tasks','dashboard'], true)): ?>
        <div class="add-task-form__field">
            <label for="add-task-subcategory">Subcategory <span>(optional)</span></label>
            <select class="add-task-form__control" id="add-task-subcategory" name="subcategory_id" disabled><option value="">No subcategory</option></select>
        </div>
        <?php endif; ?>
        <div class="add-task-form__field">
            <label for="add-task-description">Description <span>(optional)</span></label>
            <textarea class="add-task-form__control" id="add-task-description" name="description" rows="3"></textarea>
        </div>

        <div class="add-task-form__field">
            <label for="add-task-due-date">Due date</label>
            <input class="add-task-form__control" id="add-task-due-date" name="due_date" type="date" required>
        </div>

        <?php if (($activeNav ?? '') === 'tasks'): ?>
        <div class="add-task-form__field">
            <label for="task-priority">Priority</label>
            <select class="add-task-form__control" id="task-priority" name="priority"><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option></select>
        </div>
        <p id="task-form-error" role="alert" hidden></p>
        <?php endif; ?>
        <fieldset class="loyalty-fields">
            <legend>Loyalty Points</legend>
            <p class="loyalty-fields__note">Rewards apply once for on-time completion; missed deadlines incur one penalty.</p>
            <div class="loyalty-fields__grid">
                <div class="add-task-form__field">
                    <label for="completion-reward">Completion reward (LP)</label>
                    <input class="add-task-form__control" id="completion-reward" name="completion_reward" type="number" min="0" step="1" value="0" inputmode="numeric" aria-describedby="completion-reward-hint">
                    <small class="add-task-form__hint" id="completion-reward-hint">Earned when the task is completed within its deadline.</small>
                </div>
                <div class="add-task-form__field">
                    <label for="failure-penalty">Failure penalty (LP)</label>
                    <input class="add-task-form__control" id="failure-penalty" name="failure_penalty" type="number" min="0" step="1" value="0" inputmode="numeric" aria-describedby="failure-penalty-hint">
                    <small class="add-task-form__hint" id="failure-penalty-hint">Deducted when the task deadline is missed.</small>
                </div>
            </div>
        </fieldset>

        <div class="add-task-form__actions">
            <button class="button button--primary" type="submit">Save task</button>
        </div>
    </form>
</dialog>
