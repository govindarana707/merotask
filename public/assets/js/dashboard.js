(() => {
    'use strict';

    let timeZone = document.querySelector('meta[name="user-timezone"]').content;
    const timeZoneResolved = document.querySelector('meta[name="user-timezone-resolved"]')?.content !== 'false';
    const dateElement = document.getElementById('nepal-date');
    const clockElement = document.getElementById('nepal-clock');
    const greetingElement = document.getElementById('greeting-text');
    const addTaskForm = document.getElementById('add-task-form');
    const addTaskDialog = document.getElementById('add-task-dialog');
    const addTaskCategory = document.getElementById('add-task-category-selector');
    const editTaskDialog = document.getElementById('edit-task-dialog');
    const editTaskForm = document.getElementById('edit-task-form');
    const editTaskCategory = document.getElementById('edit-task-category-selector');
    const editTaskTitle = document.querySelector('[data-edit-task-title]');
    const addTaskSubcategory = document.getElementById('add-task-subcategory');
    const editTaskSubcategory = document.getElementById('edit-task-subcategory');
    let dashboardCategories = [];
    function setSubcategoryOptions(control, selector, selected = '') {
        if (!control || !selector) return;
        const name = window.MeroTaskCategorySelect.getValue(selector);
        const children = dashboardCategories.find(category => category.name === name)?.subcategories || [];
        control.replaceChildren(new Option('No subcategory', ''), ...children.map(child => new Option(child.name, child.id)));
        control.disabled = children.length === 0;
        control.value = children.some(child => child.id === selected) ? selected : '';
    }
    [[addTaskCategory, addTaskSubcategory], [editTaskCategory, editTaskSubcategory]].forEach(([selector, control]) => {
        selector?.querySelector('[data-category-value]')?.addEventListener('change', () => setSubcategoryOptions(control, selector));
    });
    const taskPreviewData = document.getElementById('task-preview-data');
    const tasks = new Map(
        taskPreviewData ? JSON.parse(taskPreviewData.textContent).map((task) => [task.id, task]) : [],
    );
    let dateFormatter;
    let dateKeyFormatter;
    let clockFormatter;
    let hourFormatter;
    let activeDate;
    let clockTimer;
    let taskDeletePending = false;
    const pendingTaskOperations = new Set();

    const authFlash = document.querySelector('[data-auth-toast-flash]');
    if (authFlash) {
        window.MeroToast.show(authFlash.dataset.message, authFlash.dataset.type);
        authFlash.remove();
    }

    function setTimeZone(zone) {
        timeZone = zone;
        dateFormatter = new Intl.DateTimeFormat('en-US', {
            timeZone,
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });
        dateKeyFormatter = new Intl.DateTimeFormat('en-CA', {
            timeZone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        });
        clockFormatter = new Intl.DateTimeFormat('en-US', {
            timeZone,
            hour: 'numeric',
            minute: '2-digit',
            second: '2-digit',
            hourCycle: 'h12',
        });
        hourFormatter = new Intl.DateTimeFormat('en-US', {
            timeZone,
            hour: 'numeric',
            hourCycle: 'h23',
        });
        activeDate = dateKeyFormatter.format(new Date());
    }

    function startClock() {
        updateClock();
        if (clockTimer === undefined) clockTimer = window.setInterval(updateClock, 1000);
    }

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

    let breakClockOffset=0,breakResumePending=false;
    function updateBreakNotices() {
        const root=document.getElementById('dashboard-breaks');
        if(!root)return;
        const periods=[...root.querySelectorAll('[data-break-period]')];
        if(!periods.length)return;
        const now=Date.now()+breakClockOffset;
        let expiredBreak=false;
        periods.forEach(notice=>{
            const active=Date.parse(notice.dataset.breakStart)<=now;
            notice.hidden=Boolean(notice.dataset.breakEnd)&&Date.parse(notice.dataset.breakEnd)<=now;
            if(notice.hidden&&!notice.dataset.expiryHandled&&!breakResumePending){
                notice.dataset.expiryHandled='true';expiredBreak=true;
            }
            notice.dataset.breakActive=String(active);
            notice.querySelector('[data-break-heading]').textContent=active?'Break Mode is active':'Upcoming scheduled break';
            notice.querySelector('[data-resume-system]').hidden=!active;
        });
        root.hidden=periods.every(notice=>notice.hidden);
        // One normal sync/read at expiry; the existing clock does not poll the API.
        if(expiredBreak)void loadDashboardData();
    }

    function updateClock() {
        const now = new Date();
        const parts = hourFormatter.formatToParts(now);
        const hour = Number(parts.find((part) => part.type === 'hour')?.value ?? 0);
        const currentDate = dateKeyFormatter.format(now);

        dateElement.textContent = dateFormatter.format(now);
        clockElement.textContent = clockFormatter.format(now);
        clockElement.dateTime = now.toISOString();
        greetingElement.textContent = greetingFor(hour);
        if (currentDate !== activeDate) {
            window.location.reload();
            return;
        }
        updateBreakNotices();
    }

    function showTaskFailure(failure) {
        const status = Number(failure?.status || 0);
        const networkOrServerError = status === 0 || status >= 500
            || ['NETWORK_ERROR', 'REQUEST_TIMEOUT', 'INVALID_RESPONSE', 'UNEXPECTED_RESPONSE'].includes(failure?.code);
        window.MeroToast.show(
            networkOrServerError ? 'Network or server error.'
                : (failure?.message ? `Task operation failed: ${failure.message}` : 'Task operation failed.'),
            'error'
        );
    }

    function disableTaskActions(taskId, exceptButton) {
        const previousStates = new Map();
        document.querySelectorAll('[data-task-id]').forEach((taskElement) => {
            if (taskElement.dataset.taskId !== taskId) return;
            taskElement.querySelectorAll('[data-demo-action], [data-open-task-edit]').forEach((button) => {
                if (button === exceptButton) return;
                previousStates.set(button, button.disabled);
                button.disabled = true;
            });
        });

        return () => previousStates.forEach((disabled, button) => {
            if (button.isConnected) button.disabled = disabled;
        });
    }

    async function loadDashboardData() {
        const container = document.getElementById('dashboard-data');
        if (!container) return;
        container.setAttribute('aria-busy', 'true');
        try {
            // Materialize due occurrences before reading tasks, including after the clock's daily reload.
            await MeroApi.post('recurring/sync', {});
            const response = await MeroApi.get('dashboard/data');
            const data = response.data;
            if (!data || typeof data.html !== 'string' || !Array.isArray(data.tasks)
                || !Array.isArray(data.categories) || !Number.isSafeInteger(data.balance)
                || typeof data.timezone !== 'string') {
                throw new Error('Dashboard data was incomplete. Please try again.');
            }
            new Intl.DateTimeFormat('en-US', { timeZone: data.timezone });
            const parsed = new DOMParser().parseFromString(data.html, 'text/html');
            const rendered = parsed.querySelector('#dashboard-data');
            if (!rendered || rendered.getAttribute('aria-busy') !== 'false') {
                throw new Error('Dashboard data could not be displayed. Please try again.');
            }

            dashboardCategories = data.categories;
            [addTaskCategory, editTaskCategory].forEach((selector) => {
                if (selector) window.MeroTaskCategorySelect.setOptions(selector, data.categories);
            });
            setSubcategoryOptions(addTaskSubcategory, addTaskCategory, addTaskSubcategory?.value);
            setSubcategoryOptions(editTaskSubcategory, editTaskCategory, editTaskSubcategory?.value);
            tasks.clear();
            data.tasks.forEach((task) => {
                if (task && typeof task.id === 'string') tasks.set(task.id, task);
            });
            const loaded = document.importNode(rendered, true);
            container.replaceWith(loaded);
            const breakNotices=document.getElementById('dashboard-breaks');
            breakClockOffset=breakNotices?Date.parse(breakNotices.dataset.serverNow)-Date.now():0;
            setTimeZone(data.timezone);
            const clockBlock = document.querySelector('.clock-block');
            if (clockBlock) {
                clockBlock.removeAttribute('aria-busy');
                clockBlock.setAttribute('aria-label', `Current date and time in ${data.timezone}`);
            }
            startClock();
            const balance = document.querySelector('[data-loyalty-balance]');
            if (balance) {
                balance.textContent = `${data.balance.toLocaleString('en-US')} LP`;
                balance.removeAttribute('aria-busy');
            }
            const addButton = document.querySelector('.add-task-button');
            if (addButton) {
                addButton.disabled = false;
                addButton.removeAttribute('aria-busy');
            }
        } catch (error) {
            const current = document.getElementById('dashboard-data');
            if (current) {
                window.MeroToast.show('Dashboard data could not be loaded.', 'error');
                window.MeroUi.renderLoadError(
                    current,
                    error && typeof error.message === 'string'
                        ? error.message
                        : 'Unable to load dashboard data. Please try again.',
                    loadDashboardData,
                );
                current.removeAttribute('aria-busy');
            }
        }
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
            name.textContent = task.subcategory ? task.category + ' / ' + task.subcategory : task.category;
        });
    }

    function openTaskEditor(taskId, opener) {
        const task = tasks.get(taskId);

        if (!task) {
            throw new Error(`Task "${taskId}" is not available in this preview.`);
        }
        if (pendingTaskOperations.has(task.id)) {
            return;
        }
        if (task.status === 'suspended') return;

        const dropdown = opener.closest('.dropdown');

        if (dropdown) {
            closeDropdown(dropdown, true);
        }

        editTaskForm.elements.task_id.value = task.id;
        editTaskTitle.textContent = task.title;
        window.MeroTaskCategorySelect.setValue(editTaskCategory, task.category);
        setSubcategoryOptions(editTaskSubcategory, editTaskCategory, task.subcategory_id || '');
        editTaskDialog.showModal();
        editTaskCategory.querySelector('[data-category-trigger]').focus();
    }

    setTimeZone(timeZone);
    if (document.getElementById('dashboard-data')?.getAttribute('aria-busy') === 'true') {
        loadDashboardData();
    }
    if (timeZoneResolved) startClock();

    addTaskForm?.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!addTaskForm.reportValidity() || !window.MeroTaskCategorySelect.validate(addTaskCategory)) {
            return;
        }

        const button = addTaskForm.querySelector('[type="submit"]');
        const loading = window.MeroActionLoading.start(button, 'Adding task...');
        if (!loading) return;
        try {
            await MeroApi.post('tasks/save', Object.fromEntries(new FormData(addTaskForm)));
            window.MeroToast.show('Task created successfully.', 'success');
            MeroApi.emit('task:created');
            await loadDashboardData();
            addTaskDialog.close();
            addTaskForm.reset();
            window.MeroTaskCategorySelect.setValue(addTaskCategory, '');
            setSubcategoryOptions(addTaskSubcategory, addTaskCategory);
        } catch (failure) {
            showTaskFailure(failure);
        } finally {
            loading.finish();
        }
    });

    document.addEventListener('click', async (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const resumeSystem=target.closest('[data-resume-system]');
        if(resumeSystem){
            if(breakResumePending)return;
            breakResumePending=true;
            let loading=null;
            try{
                const confirmation=await window.MeroConfirm.confirm({title:'Resume System?',text:'Today’s habits with time remaining return to Pending. Expired and historical habits stay suspended.',confirmButtonText:'Resume System',confirmButtonColor:'#166534'});
                if(!confirmation.isConfirmed)return;
                loading=window.MeroActionLoading.start(resumeSystem,'Resuming...');
                if(!loading)return;
                await MeroApi.post('breaks/resume',{id:resumeSystem.dataset.resumeSystem});
                window.MeroToast.show('System resumed successfully.','success');
                MeroApi.emit('break:updated');
                await loadDashboardData();
            }catch(failure){
                window.MeroToast.show(failure.message||'Unable to resume the system.','error');
            }finally{
                loading?.finish();breakResumePending=false;
            }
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

            const task = tasks.get(demoAction.closest('[data-task-id]')?.dataset.taskId);
            if (!task) return;
            if (task.status === 'suspended' && action !== 'delete') return;
            if (action === 'delete') {
                if (taskDeletePending || pendingTaskOperations.has(task.id)) return;
                taskDeletePending = true;
                pendingTaskOperations.add(task.id);
                const dropdown = demoAction.closest('.dropdown');
                const dropdownTrigger = dropdown?.querySelector('[data-dropdown-trigger]');
                let loading = null;
                let restoreTaskActions = null;
                try {
                    const confirmation = await window.MeroConfirm.confirm({
                        title: 'Delete Task?',
                        text: 'Are you sure you want to delete this task? This action cannot be undone.',
                        confirmButtonText: 'Yes, delete it',
                    });
                    if (!confirmation.isConfirmed) {
                        if (dropdown) closeDropdown(dropdown);
                        dropdownTrigger?.focus();
                        return;
                    }
                    loading = window.MeroActionLoading.start(demoAction, 'Deleting...');
                    if (!loading) return;
                    restoreTaskActions = disableTaskActions(task.id, demoAction);
                    try {
                        await MeroApi.post('tasks/delete', {id:task.id, revision:task.revision});
                        window.MeroToast.show('Task deleted successfully.', 'success');
                        MeroApi.emit('task:deleted');
                        await loadDashboardData();
                    } catch (failure) {
                        showTaskFailure(failure);
                    } finally {
                        loading.finish();
                        loading = null;
                        restoreTaskActions?.();
                        restoreTaskActions = null;
                    }
                } catch (failure) {
                    if (dropdown) closeDropdown(dropdown, true);
                    showTaskFailure(failure);
                } finally {
                    loading?.finish();
                    restoreTaskActions?.();
                    pendingTaskOperations.delete(task.id);
                    taskDeletePending = false;
                }
            } else if (['start','complete','reopen'].includes(action)) {
                if (pendingTaskOperations.has(task.id)) return;
                const actionLabels = {
                    start: 'Starting...',
                    complete: 'Completing...',
                    reopen: 'Reopening...',
                };
                const loading = window.MeroActionLoading.start(demoAction, actionLabels[action]);
                if (!loading) return;
                pendingTaskOperations.add(task.id);
                const restoreTaskActions = disableTaskActions(task.id, demoAction);
                try {
                    await MeroApi.post('tasks/status', {
                        id:task.id,revision:task.revision,status:{start:'in_progress',complete:'completed',reopen:'pending'}[action]
                    });
                    const successMessage = action === 'complete' ? 'Task completed successfully.'
                        : action === 'reopen' ? 'Task reopened successfully.' : 'Task updated successfully.';
                    window.MeroToast.show(successMessage, 'success');
                    MeroApi.emit('task:updated');
                    await loadDashboardData();
                } catch (failure) {
                    showTaskFailure(failure);
                } finally {
                    loading.finish();
                    restoreTaskActions();
                    pendingTaskOperations.delete(task.id);
                }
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

        const button = editTaskForm.querySelector('[type="submit"]');
        if (pendingTaskOperations.has(task.id)) return;
        const loading = window.MeroActionLoading.start(button, 'Saving changes...');
        if (!loading) return;
        pendingTaskOperations.add(task.id);
        const restoreTaskActions = disableTaskActions(task.id, null);
        try {
            await MeroApi.post('tasks/save', {...task, category:window.MeroTaskCategorySelect.getValue(editTaskCategory), subcategory_id:editTaskSubcategory.value});
            window.MeroToast.show('Task updated successfully.', 'success');
            MeroApi.emit('task:updated');
            await loadDashboardData();
            editTaskDialog.close();
        } catch (failure) {
            showTaskFailure(failure);
        } finally {
            loading.finish();
            restoreTaskActions();
            pendingTaskOperations.delete(task.id);
        }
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
