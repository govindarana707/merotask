<dialog class="task-dialog task-category-edit-dialog" id="edit-task-dialog" aria-labelledby="edit-task-dialog-title">
    <div class="task-dialog__header">
        <h2 class="task-dialog__title" id="edit-task-dialog-title">Edit Task</h2>
        <button class="button button--neutral" type="button" data-close-task-edit>Cancel</button>
    </div>
    <form class="task-dialog__body task-category-edit-form" id="edit-task-form" novalidate>
        <input type="hidden" name="task_id">
        <div class="task-category-edit-form__task">
            <span>Task</span>
            <strong data-edit-task-title></strong>
        </div>
        <?php
        $categorySelectId = 'edit-task-category';
        $categorySelectName = 'category';
        $categorySelectValue = '';
        include __DIR__ . DIRECTORY_SEPARATOR . 'category-select.php';
        ?>
        <p class="task-category-edit-form__note">Only the category changes in this preview. Other task details remain unchanged.</p>
        <div class="add-task-form__actions">
            <button class="button button--primary" type="submit">Save Changes</button>
        </div>
    </form>
</dialog>
