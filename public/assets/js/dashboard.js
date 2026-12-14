(() => {
    'use strict';

    const timeZone = document.querySelector('meta[name="user-timezone"]').content;
    const dateElement = document.getElementById('nepal-date');
    const clockElement = document.getElementById('nepal-clock');
    const greetingElement = document.getElementById('greeting-text');
    const noticeElement = document.getElementById('demo-notice');
    const addTaskForm = document.getElementById('add-task-form');
    const addTaskCategory = document.getElementById('add-task-category-selector');
    const editTaskDialog = document.getElementById('edit-task-dialog');
    const editTaskForm = document.getElementById('edit-task-form');
    const editTaskCategory = document.getElementById('edit-task-category-selector');
    const editTaskTitle = document.querySelector('[data-edit-task-title]');
    const taskPreviewData = document.getElementById('task-preview-data');
    const tasks = new Map(
        JSON.parse(taskPreviewData.textContent).map((task) => [task.id, task]),
    );
    const dateFormatter = new Intl.DateTimeFormat('en-US', {
        timeZone,
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
    const dateKeyFormatter = new Intl.DateTimeFormat('en-CA', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    });
    const clockFormatter = new Intl.DateTimeFormat('en-US', {
        timeZone,
        hour: 'numeric',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h12',
    });
    let activeDate = dateKeyFormatter.format(new Date());
    let noticeTimeout;

    function greetingFor(hour) {
        if (hour < 12) {
            return 'Good morning';
        }

        if (hour < 17) {
            return 'Good afternoon';
        }

        return 'Good evening';
    }

    function closeDropdown(dropdown, returnFocus = false) {
        const trigger = dropdown.querySelector('[data-dropdown-trigger]');
        const panel = document.getElementById(trigger?.getAttribute('aria-controls') ?? '');

        if (!trigger || !panel) {
            return;
        }

        trigger.setAttribute('aria-expanded', 'false');
        panel.hidden = true;

        if (returnFocus) {
            trigger.focus();
        }
    }

    function updateClock() {
        const now = new Date();
        const parts = new Intl.DateTimeFormat('en-US', {
            timeZone,
            hour: 'numeric',
            hourCycle: 'h23',
        }).formatToParts(now);
        const hour = Number(parts.find((part) => part.type === 'hour')?.value ?? 0);
        const currentDate = dateKeyFormatter.format(now);

        dateElement.textContent = dateFormatter.format(now);
        clockElement.textContent = clockFormatter.format(now);
        clockElement.dateTime = now.toISOString();
        greetingElement.textContent = greetingFor(hour);

        if (currentDate !== activeDate) {
            window.location.reload();
        }
    }

    function showDemoNotice(message) {
        noticeElement.textContent = message;
        noticeElement.classList.add('is-visible');
        window.clearTimeout(noticeTimeout);
        noticeTimeout = window.setTimeout(() => {
            noticeElement.classList.remove('is-visible');
        }, 5000);
    }

    function updateTaskCategory(task) {
        document.querySelectorAll('[data-task-category-id]').forEach((categoryDisplay) => {
            if (categoryDisplay.getAttribute('data-task-category-id') !== task.id) {
                return;
            }

            const icon = categoryDisplay.querySelector('[data-task-category-icon]');
            const name = categoryDisplay.querySelector('[data-task-category-name]');

            if (!icon || !name) {
                throw new Error('Task category preview is missing its icon or name.');
            }

            icon.replaceChildren(window.MeroTaskCategorySelect.createIcon(task.category));
            name.textContent = task.category;
        });
    }

    function openTaskEditor(taskId, opener) {
        const task = tasks.get(taskId);

        if (!task) {
            throw new Error(`Task "${taskId}" is not available in this preview.`);
        }

        const dropdown = opener.closest('.dropdown');

        if (dropdown) {
            closeDropdown(dropdown, true);
        }

        editTaskForm.elements.task_id.value = task.id;
        editTaskTitle.textContent = task.title;
        window.MeroTaskCategorySelect.setValue(editTaskCategory, task.category);
        editTaskDialog.showModal();
        editTaskCategory.querySelector('[data-category-trigger]').focus();
    }

    updateClock();
    window.setInterval(updateClock, 1000);

    addTaskForm?.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!addTaskForm.reportValidity() || !window.MeroTaskCategorySelect.validate(addTaskCategory)) {
            return;
        }

        const button = addTaskForm.querySelector('[type="submit"]');
        if (button.disabled) return;
        button.disabled = true;
        try {await MeroApi.post('tasks/save',Object.fromEntries(new FormData(addTaskForm)));MeroApi.emit('task:created');window.location.reload();}
        catch(error){showDemoNotice(error.message);button.disabled=false;}
    });

    document.addEventListener('click', async (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const editDialogClose = target.closest('[data-close-task-edit]');

        if (editDialogClose) {
            editTaskDialog.close();
            return;
        }

        const editTaskOpener = target.closest('[data-open-task-edit]');

        if (editTaskOpener) {
            openTaskEditor(editTaskOpener.getAttribute('data-open-task-edit'), editTaskOpener);
            return;
        }

        const dialogClose = target.closest('[data-close-dialog]');

        if (dialogClose) {
            dialogClose.closest('dialog')?.close();
            return;
        }

        const dialogOpener = target.closest('[data-open-dialog]');

        if (dialogOpener) {
            const dialog = document.getElementById(dialogOpener.getAttribute('data-open-dialog'));

            if (dialog instanceof HTMLDialogElement) {
                dialog.showModal();
            }

            const dropdown = dialogOpener.closest('.dropdown');

            if (dropdown) {
                closeDropdown(dropdown);
            }

            return;
        }

        const demoAction = target.closest('[data-demo-action]');

        if (demoAction) {
            if (demoAction instanceof HTMLAnchorElement) {
                event.preventDefault();
            }

            const action = demoAction.getAttribute('data-demo-action');
            const taskTitle = demoAction.getAttribute('data-task-title');

            if (action === 'delete' && !window.confirm('Delete this task?')) {
                return;
            }
            const task = tasks.get(demoAction.closest('[data-task-id]')?.dataset.taskId);
            if (task && ['start','complete','reopen','delete'].includes(action)) {
                if (demoAction.disabled) return;
                demoAction.disabled=true;
                try {
                    await MeroApi.post(action === 'delete' ? 'tasks/delete' : 'tasks/status', {
                        id:task.id,revision:task.revision,status:{start:'in_progress',complete:'completed',reopen:'pending'}[action]
                    });
                    MeroApi.emit('task:updated');window.location.reload();
                } catch(error){showDemoNotice(error.message);demoAction.disabled=false;}
            }

            const dropdown = demoAction.closest('.dropdown');

            if (dropdown) {
                closeDropdown(dropdown, true);
            }

            return;
        }
    });

    editTaskForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!window.MeroTaskCategorySelect.validate(editTaskCategory)) {
            return;
        }

        const task = tasks.get(editTaskForm.elements.task_id.value);

        if (!task) {
            throw new Error('The task being edited is no longer available.');
        }

        const button=editTaskForm.querySelector('[type="submit"]');
        if(button.disabled)return;button.disabled=true;
        try {await MeroApi.post('tasks/save',{...task,category:window.MeroTaskCategorySelect.getValue(editTaskCategory)});MeroApi.emit('task:updated');window.location.reload();}
        catch(error){showDemoNotice(error.message);button.disabled=false;}
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        const openDialog = document.querySelector('dialog[open]');

        if (openDialog) {
            event.preventDefault();
            openDialog.close();
            return;
        }
    });
})();
