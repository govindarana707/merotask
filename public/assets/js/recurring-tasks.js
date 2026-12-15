(() => {
    'use strict';

    const dataElement = document.getElementById('routine-preview-data');
    const list = document.querySelector('[data-routine-list]');

    if (!dataElement || !list) {
        return;
    }

    const routines = JSON.parse(dataElement.textContent);
    const form = document.getElementById('routine-form');
    const dialog = document.getElementById('routine-dialog');
    const categorySelector = document.getElementById('routine-category-selector');
    const title = document.getElementById('routine-dialog-title');
    const submitButton = document.querySelector('[data-save-routine]');
    const searchInput = document.querySelector('[data-routine-search]');
    const statusFilter = document.querySelector('[data-status-filter]');
    const { categories, subcategories } = JSON.parse(document.getElementById('routine-subcategory-data').textContent);
    const subcategorySelect = document.getElementById('routine-subcategory');
    const categoryFilter = document.querySelector('[data-routine-category-filter]');
    const subcategoryFilter = document.querySelector('[data-routine-subcategory-filter]');
    function setSubcategoryOptions(control, categoryName, placeholder, selected = '') {
        const parent = categories.find(item => item.name === categoryName);
        const children = parent ? subcategories.filter(item => item.category_id === parent.id) : [];
        control.replaceChildren(new Option(placeholder, ''), ...children.map(item => new Option(item.name, item.id)));
        control.disabled = children.length === 0;
        control.value = children.some(item => item.id === selected) ? selected : '';
    }
    categorySelector.querySelector('[data-category-value]').addEventListener('change', () => {
        setSubcategoryOptions(subcategorySelect, window.MeroTaskCategorySelect.getValue(categorySelector), 'No subcategory');
    });
    categoryFilter.addEventListener('change', () => {
        setSubcategoryOptions(subcategoryFilter, categoryFilter.value, 'All Subcategories');
        renderRoutines();
    });
    subcategoryFilter.addEventListener('change', renderRoutines);
    const emptyState = document.querySelector('[data-routine-empty]');
    const filterEmptyState = document.querySelector('[data-filter-empty]');
    const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    const weekdayShortNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    const iconTemplates = new Map([...document.querySelectorAll('[data-routine-icon]')]
        .map((template) => [template.dataset.routineIcon, template.content.firstElementChild]));
    const dateFormatter = new Intl.DateTimeFormat('en-US', {
        timeZone: document.querySelector('meta[name="user-timezone"]').content,
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
    let activeFrequency = 'all';
    let openMenuTrigger = null;

    function element(tag, className = '', text = '') {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        node.textContent = text;
        return node;
    }

    function formatDate(dateString) {
        if (!dateString) {
            return '';
        }
        const date = new Date(`${dateString}T12:00:00Z`);
        return dateFormatter.format(date);
    }

    function formatTime(timeString) {
        if (!timeString) {
            return '';
        }
        const [hour, minute] = timeString.split(':').map(Number);
        const suffix = hour >= 12 ? 'PM' : 'AM';
        const displayHour = hour % 12 || 12;
        return `${displayHour}:${String(minute).padStart(2, '0')} ${suffix}`;
    }

    function ordinal(number) {
        const remainder = number % 100;
        if (remainder >= 11 && remainder <= 13) {
            return `${number}th`;
        }
        return `${number}${({ 1: 'st', 2: 'nd', 3: 'rd' })[number % 10] || 'th'}`;
    }

    function recurrenceSummary(routine) {
        let summary;
        if (routine.frequency === 'daily') {
            summary = 'Every day';
        } else if (routine.frequency === 'weekly') {
            const selectedDays = [...routine.weekdays]
                .sort((first, second) => first - second)
                .map((day) => weekdays[day - 1]);
            summary = `Every ${selectedDays.join(', ').replace(/, ([^,]*)$/, ' and $1') || 'week'}`;
        } else if (routine.frequency === 'monthly') {
            summary = `Every month on the ${ordinal(Number(routine.monthDay))}`;
        } else {
            const unit = routine.intervalUnit.replace(/s$/, '');
            const count = Number(routine.intervalCount);
            summary = `Every ${count} ${unit}${count === 1 ? '' : 's'}`;
        }

        if (routine.dueTime) {
            summary += ` at ${formatTime(routine.dueTime)}`;
        }
        return `${summary}.`;
    }

    function scheduleFrequency(routine) {
        if (routine.frequency === 'daily') {
            return 'Daily';
        }
        if (routine.frequency === 'weekly') {
            const selectedDays = routine.weekdays
                .slice()
                .sort((first, second) => first - second);
            if (selectedDays.length === 1) {
                return `Every ${weekdays[selectedDays[0] - 1]}`;
            }
            return selectedDays
                .map((day) => weekdayShortNames[day - 1])
                .join(', ') || 'Weekly';
        }
        if (routine.frequency === 'monthly') {
            return `Monthly · ${ordinal(Number(routine.monthDay))}`;
        }
        const unit = routine.intervalUnit.replace(/s$/, '');
        const count = Number(routine.intervalCount);
        return `Every ${count} ${unit}${count === 1 ? '' : 's'}`;
    }

    function categoryIconName(routine) {
        return window.MeroTaskCategorySelect.getIconName(routine.category);
    }

    function appendIcon(container, name, className = '') {
        const templateIcon = iconTemplates.get(name);
        if (!templateIcon) {
            return;
        }
        const icon = templateIcon.cloneNode(true);
        if (className) {
            icon.classList.add(className);
        }
        container.append(icon);
    }

    function updateSummary() {
        const frequency = form.elements.frequency.value;
        const selectedDays = [...form.querySelectorAll('input[name="weekdays"]:checked')]
            .map((input) => Number(input.value))
            .sort((first, second) => first - second);
        const routine = {
            frequency,
            weekdays: selectedDays,
            monthDay: form.elements.monthDay.value,
            intervalCount: form.elements.intervalCount.value,
            intervalUnit: form.elements.intervalUnit.value,
            dueTime: form.elements.dueTime.value,
        };
        document.querySelector('[data-recurrence-summary]').textContent = recurrenceSummary(routine);
    }

    function updateConditionalFields() {
        const frequency = form.elements.frequency.value;
        form.querySelectorAll('[data-frequency-field]').forEach((field) => {
            const visible = field.dataset.frequencyField === frequency;
            field.hidden = !visible;
            field.querySelectorAll('input, select').forEach((input) => {
                input.disabled = !visible;
                input.required = visible && input.matches('[data-required-when-visible]');
            });
        });

        const endCondition = form.elements.endCondition.value;
        form.querySelectorAll('[data-end-field]').forEach((field) => {
            const visible = field.dataset.endField === endCondition;
            field.hidden = !visible;
            field.querySelectorAll('input, select').forEach((input) => {
                input.disabled = !visible;
                input.required = visible;
            });
        });
        updateSummary();
    }

    function updateCounters() {
        const activeCount = routines.filter((routine) => routine.active).length;
        document.querySelector('[data-total-routines]').textContent = String(routines.length);
        document.querySelector('[data-active-routines]').textContent = String(activeCount);
        document.querySelector('[data-paused-routines]').textContent = String(routines.length - activeCount);
        document.querySelector('[data-counted-routines]').textContent = String(routines.length);
    }

    function createRoutineRow(routine) {
        const row = element('tr', 'recurring-table__row');
        row.dataset.routineId = routine.id;
        row.dataset.frequency = routine.frequency;
        row.dataset.status = routine.active ? 'active' : 'paused';
        row.dataset.search = `${routine.name} ${routine.category}`.toLocaleLowerCase();

        const taskCell = element('td', 'recurring-table__task-cell');
        const taskContent = element('div', 'recurring-table__task-content');
        const iconName = categoryIconName(routine);
        const categoryIcon = element('span', `recurring-category-icon recurring-category-icon--${iconName}`);
        appendIcon(categoryIcon, iconName);
        const taskCopy = element('div', 'recurring-table__task-copy');
        taskCopy.append(
            element('h3', 'recurring-table__task-name', routine.name),
            element('p', 'recurring-table__category', routine.subcategory ? routine.category + ' / ' + routine.subcategory : routine.category)
        );
        taskContent.append(categoryIcon, taskCopy);
        taskCell.append(taskContent);

        const scheduleCell = element('td', 'recurring-table__schedule-cell');
        scheduleCell.dataset.label = 'Schedule';
        const scheduleCopy = element('div', 'recurring-table__schedule-copy');
        scheduleCopy.append(
            element('p', 'recurring-table__schedule-frequency', scheduleFrequency(routine))
        );
        const scheduleTime = element('p', 'recurring-table__schedule-time');
        appendIcon(scheduleTime, 'clock');
        scheduleTime.append(element('span', '', routine.dueTime ? formatTime(routine.dueTime) : 'Anytime'));
        scheduleCopy.append(scheduleTime);
        scheduleCell.append(scheduleCopy);

        const nextCell = element('td', 'recurring-table__next-cell');
        nextCell.dataset.label = 'Next Run';
        const hasNextRun = routine.active && routine.nextOccurrence;
        const nextRun = element('span', `recurring-table__next-run${hasNextRun ? '' : ' recurring-table__next-run--empty'}`);
        if (hasNextRun) {
            appendIcon(nextRun, 'calendar');
            nextRun.append(element('span', '', formatDate(routine.nextOccurrence)));
        } else {
            nextRun.textContent = '—';
        }
        nextCell.append(nextRun);

        const pointsCell = element('td', 'recurring-table__points-cell');
        pointsCell.dataset.label = 'LP';
        const pointsCopy = element('div', 'recurring-table__points-copy');
        const penalty = Number(routine.failurePenalty);
        pointsCopy.append(
            element('span', 'recurring-table__reward', `+${Number(routine.completionReward).toLocaleString()} LP`),
            element('span', `recurring-table__penalty${penalty === 0 ? ' recurring-table__penalty--zero' : ''}`, `${penalty === 0 ? '' : '−'}${penalty.toLocaleString()} LP`)
        );
        pointsCell.append(pointsCopy);

        const statusCell = element('td', 'recurring-table__status-cell');
        statusCell.dataset.label = 'Status';
        statusCell.append(element(
            'span',
            `recurring-status-badge${routine.active ? ' recurring-status-badge--active' : ''}`,
            routine.active ? 'Active' : 'Paused'
        ));

        const actionsCell = element('td', 'recurring-table__actions-cell');
        actionsCell.dataset.label = 'Actions';
        const menuId = `routine-actions-${routine.id}`;
        const menuTrigger = element('button', 'recurring-action-trigger');
        menuTrigger.type = 'button';
        menuTrigger.setAttribute('aria-label', `Actions for ${routine.name}`);
        menuTrigger.setAttribute('aria-haspopup', 'menu');
        menuTrigger.setAttribute('aria-expanded', 'false');
        menuTrigger.setAttribute('aria-controls', menuId);
        menuTrigger.dataset.actionMenuTrigger = '';
        appendIcon(menuTrigger, 'more-vertical');

        const menu = element('div', 'recurring-action-menu');
        menu.id = menuId;
        menu.hidden = true;
        menu.setAttribute('role', 'menu');
        menu.setAttribute('aria-label', `Actions for ${routine.name}`);
        [
            ['edit', 'Edit routine', ''],
            ['toggle', routine.active ? 'Pause routine' : 'Resume routine', ''],
            ['archive', 'Archive routine', 'recurring-action-menu__item--danger'],
        ].forEach(([action, label, extraClass]) => {
            const menuItem = element('button', `recurring-action-menu__item ${extraClass}`.trim(), label);
            menuItem.type = 'button';
            menuItem.dataset.routineAction = action;
            menuItem.setAttribute('role', 'menuitem');
            menuItem.tabIndex = -1;
            menu.append(menuItem);
        });
        actionsCell.append(menuTrigger, menu);

        row.append(taskCell, scheduleCell, nextCell, pointsCell, statusCell, actionsCell);
        return row;
    }

    function renderRoutines() {
        closeActionMenu();
        const query = searchInput.value.trim().toLocaleLowerCase();
        const status = statusFilter.value;
        const visible = routines.filter((routine) => {
            const statusMatches = status === 'all' || (status === 'active') === routine.active;
            return (activeFrequency === 'all' || routine.frequency === activeFrequency)
                && statusMatches
                && (!categoryFilter.value || routine.category === categoryFilter.value)
                && (!subcategoryFilter.value || routine.subcategory_id === subcategoryFilter.value)
                && `${routine.name} ${routine.category}`.toLocaleLowerCase().includes(query);
        });
        list.replaceChildren(...visible.map(createRoutineRow));
        document.querySelector('[data-visible-routines]').textContent = String(visible.length);
        emptyState.hidden = routines.length !== 0;
        filterEmptyState.hidden = routines.length === 0 || visible.length !== 0;
        updateCounters();
    }

    function focusRoutineAction(id) {
        const row = [...list.querySelectorAll('[data-routine-id]')]
            .find((item) => item.dataset.routineId === id);
        const button = row?.querySelector('[data-action-menu-trigger]');
        (button || document.querySelector('[data-open-routine-dialog]')).focus();
    }

    function closeActionMenu(returnFocus = false) {
        if (!openMenuTrigger) {
            return;
        }
        const trigger = openMenuTrigger;
        const menu = document.getElementById(trigger.getAttribute('aria-controls'));
        trigger.setAttribute('aria-expanded', 'false');
        if (menu) {
            menu.hidden = true;
        }
        openMenuTrigger = null;
        if (returnFocus && trigger.isConnected) {
            trigger.focus();
        }
    }

    function positionActionMenu(trigger, menu) {
        const triggerRect = trigger.getBoundingClientRect();
        const menuRect = menu.getBoundingClientRect();
        const margin = 8;
        const top = triggerRect.bottom + menuRect.height + margin <= window.innerHeight
            ? triggerRect.bottom + 4
            : Math.max(margin, triggerRect.top - menuRect.height - 4);
        const left = Math.min(
            Math.max(margin, triggerRect.right - menuRect.width),
            window.innerWidth - menuRect.width - margin
        );
        menu.style.top = `${top}px`;
        menu.style.left = `${left}px`;
    }

    function openActionMenu(trigger) {
        if (openMenuTrigger === trigger) {
            closeActionMenu(true);
            return;
        }
        closeActionMenu();
        const menu = document.getElementById(trigger.getAttribute('aria-controls'));
        if (!menu) {
            return;
        }
        openMenuTrigger = trigger;
        trigger.setAttribute('aria-expanded', 'true');
        menu.hidden = false;
        positionActionMenu(trigger, menu);
        menu.querySelector('[role="menuitem"]').focus();
    }

    function resetForm() {
        form.reset();
        form.elements.routine_id.value = '';
        window.MeroTaskCategorySelect.setValue(categorySelector, 'Uncategorized');
        setSubcategoryOptions(subcategorySelect, 'Uncategorized', 'No subcategory');
        form.elements.frequency.value = 'daily';
        form.elements.startDate.value = new Intl.DateTimeFormat('en-CA', {
            timeZone: document.querySelector('meta[name="user-timezone"]').content,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(new Date());
        form.elements.intervalCount.value = '1';
        form.elements.monthDay.value = '1';
        form.elements.completionReward.value = '0';
        form.elements.failurePenalty.value = '0';
        updateConditionalFields();
    }

    function openEditor(routine = null) {
        resetForm();
        if (routine) {
            title.textContent = 'Edit Recurring Task';
            submitButton.textContent = 'Save changes';
            form.elements.routine_id.value = routine.id;
            form.elements.name.value = routine.name;
            form.elements.description.value = routine.description;
            window.MeroTaskCategorySelect.setValue(categorySelector, routine.category);
            setSubcategoryOptions(subcategorySelect, routine.category, 'No subcategory', routine.subcategory_id || '');
            form.elements.priority.value = routine.priority.toLocaleLowerCase();
            form.elements.frequency.value = routine.frequency;
            form.elements.monthDay.value = String(routine.monthDay);
            form.elements.intervalCount.value = String(routine.intervalCount);
            form.elements.intervalUnit.value = routine.intervalUnit;
            form.elements.startDate.value = routine.startDate;
            form.elements.dueTime.value = routine.dueTime;
            form.elements.endCondition.value = routine.endCondition;
            form.elements.endDate.value = routine.endDate;
            form.elements.occurrenceCount.value = routine.occurrenceCount;
            form.elements.completionReward.value = String(routine.completionReward);
            form.elements.failurePenalty.value = String(routine.failurePenalty);
            form.elements.active.checked = routine.active;
            form.querySelectorAll('input[name="weekdays"]').forEach((input) => {
                input.checked = routine.weekdays.includes(Number(input.value));
            });
        } else {
            title.textContent = 'Add Recurring Task';
            submitButton.textContent = 'Add routine';
        }
        updateConditionalFields();
        dialog.showModal();
    }

    function readFormRoutine(id) {
        return {
            id,
            name: form.elements.name.value.trim(),
            description: form.elements.description.value.trim(),
            category: form.elements.category.value,
            subcategory_id: subcategorySelect.value,
            priority: form.elements.priority.value,
            frequency: form.elements.frequency.value,
            weekdays: [...form.querySelectorAll('input[name="weekdays"]:checked')].map((input) => Number(input.value)),
            monthDay: Number(form.elements.monthDay.value),
            intervalCount: Number(form.elements.intervalCount.value),
            intervalUnit: form.elements.intervalUnit.value,
            startDate: form.elements.startDate.value,
            dueTime: form.elements.dueTime.value,
            nextOccurrence: '',
            endCondition: form.elements.endCondition.value,
            endDate: form.elements.endDate.value,
            occurrenceCount: form.elements.occurrenceCount.value,
            completionReward: Number(form.elements.completionReward.value),
            failurePenalty: Number(form.elements.failurePenalty.value),
            active: form.elements.active.checked,
        };
    }

    function showOperationFailure(error) {
        const code = error?.code;
        const status = Number(error?.status || 0);
        const networkOrServerFailure = status >= 500 || status === 0
            || ['NETWORK_ERROR', 'REQUEST_TIMEOUT', 'INVALID_RESPONSE', 'UNEXPECTED_RESPONSE'].includes(code);
        window.MeroToast.show(
            networkOrServerFailure ? 'Network or server error.' : 'Operation failed.',
            'error'
        );
    }

    function validateForm() {
        const weekdayInputs = [...form.querySelectorAll('input[name="weekdays"]')];
        const selectedWeekday = weekdayInputs.some((input) => input.checked);
        weekdayInputs[0].setCustomValidity(form.elements.frequency.value === 'weekly' && !selectedWeekday
            ? 'Choose at least one weekday.'
            : '');
        form.elements.endDate.setCustomValidity(
            form.elements.endCondition.value === 'on_date'
                && form.elements.endDate.value < form.elements.startDate.value
                ? 'End date must be on or after the start date.'
                : ''
        );
        return form.reportValidity() && window.MeroTaskCategorySelect.validate(categorySelector);
    }

    document.querySelector('[data-open-routine-dialog]').addEventListener('click', () => openEditor());
    document.querySelector('[data-close-routine-dialog]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            dialog.close();
        }
    });
    form.elements.frequency.addEventListener('change', updateConditionalFields);
    form.elements.endCondition.addEventListener('change', updateConditionalFields);
    form.addEventListener('input', updateSummary);
    form.addEventListener('change', updateSummary);
    searchInput.addEventListener('input', renderRoutines);
    statusFilter.addEventListener('change', renderRoutines);

    document.querySelectorAll('[data-frequency-filter]').forEach((button) => {
        button.addEventListener('click', () => {
            activeFrequency = button.dataset.frequencyFilter;
            document.querySelectorAll('[data-frequency-filter]').forEach((filter) => {
                const selected = filter === button;
                filter.classList.toggle('is-active', selected);
                filter.setAttribute('aria-pressed', String(selected));
            });
            renderRoutines();
        });
    });

    list.addEventListener('click', async (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const menuTrigger = target?.closest('[data-action-menu-trigger]');
        if (menuTrigger) {
            openActionMenu(menuTrigger);
            return;
        }
        const button = target?.closest('[data-routine-action]');
        if (!button) {
            return;
        }
        const row = button.closest('[data-routine-id]');
        const routineIndex = routines.findIndex((routine) => routine.id === row.dataset.routineId);
        if (routineIndex < 0) {
            return;
        }
        const routine = routines[routineIndex];

        if (button.dataset.routineAction === 'edit') {
            closeActionMenu(true);
            openEditor(routine);
        } else if (button.dataset.routineAction === 'toggle') {
            const loading = window.MeroActionLoading.start(
                button,
                routine.active ? 'Pausing routine...' : 'Resuming routine...'
            );
            if (!loading) return;
            try {
                const result=await MeroApi.post('recurring/toggle',{id:routine.id,revision:routine.revision});
                routines.splice(0,routines.length,...result.data.routines);renderRoutines();focusRoutineAction(routine.id);
                window.MeroToast.show(routine.active ? 'Routine paused successfully.' : 'Routine resumed successfully.', 'success');MeroApi.emit('recurring:updated');
            } catch(error){showOperationFailure(error);}
            finally { loading.finish(); }
        } else if (button.dataset.routineAction === 'archive') {
            if (button.disabled) return;
            if (!window.confirm(`Delete “${routine.name}”? Generated tasks will be kept.`)) {
                closeActionMenu(true);
                return;
            }
            const loading = window.MeroActionLoading.start(button, 'Deleting routine...');
            if (!loading) return;
            try {
            const result=await MeroApi.post('recurring/delete',{id:routine.id,revision:routine.revision});
            routines.splice(0,routines.length,...result.data.routines);
            renderRoutines();
            const nextRoutine = routines[Math.min(routineIndex, routines.length - 1)];
            if (nextRoutine) {
                focusRoutineAction(nextRoutine.id);
            } else {
                document.querySelector('[data-open-routine-dialog]').focus();
            }
            window.MeroToast.show('Routine deleted successfully.', 'success');MeroApi.emit('recurring:updated');
            } catch(error){showOperationFailure(error);}
            finally { loading.finish(); }
        }
    });

    list.addEventListener('keydown', (event) => {
        const menuItem = event.target instanceof Element
            ? event.target.closest('[role="menuitem"]')
            : null;
        if (!menuItem) {
            return;
        }
        const menu = menuItem.closest('[role="menu"]');
        const items = [...menu.querySelectorAll('[role="menuitem"]')];
        const currentIndex = items.indexOf(menuItem);
        let nextIndex = currentIndex;
        if (event.key === 'ArrowDown') {
            nextIndex = (currentIndex + 1) % items.length;
        } else if (event.key === 'ArrowUp') {
            nextIndex = (currentIndex - 1 + items.length) % items.length;
        } else if (event.key === 'Home') {
            nextIndex = 0;
        } else if (event.key === 'End') {
            nextIndex = items.length - 1;
        } else {
            return;
        }
        event.preventDefault();
        items[nextIndex].focus();
    });

    document.addEventListener('pointerdown', (event) => {
        if (!openMenuTrigger || !(event.target instanceof Node)) {
            return;
        }
        const menu = document.getElementById(openMenuTrigger.getAttribute('aria-controls'));
        if (openMenuTrigger.contains(event.target) || menu?.contains(event.target)) {
            return;
        }
        closeActionMenu();
    });

    document.addEventListener('focusin', (event) => {
        if (!openMenuTrigger || !(event.target instanceof Node)) {
            return;
        }
        const menu = document.getElementById(openMenuTrigger.getAttribute('aria-controls'));
        if (openMenuTrigger.contains(event.target) || menu?.contains(event.target)) {
            return;
        }
        closeActionMenu();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && openMenuTrigger) {
            event.preventDefault();
            closeActionMenu(true);
        }
    });

    const repositionOpenMenu = () => {
        if (!openMenuTrigger) {
            return;
        }
        const menu = document.getElementById(openMenuTrigger.getAttribute('aria-controls'));
        if (menu) {
            positionActionMenu(openMenuTrigger, menu);
        }
    };
    window.addEventListener('resize', repositionOpenMenu);
    window.addEventListener('scroll', repositionOpenMenu, true);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!validateForm()) {
            return;
        }
        const routineId = form.elements.routine_id.value;
        const routine = readFormRoutine(routineId || null);
        const existingIndex = routines.findIndex((item) => item.id === routineId);
        const loading = window.MeroActionLoading.start(
            submitButton,
            existingIndex < 0 ? 'Adding routine...' : 'Saving changes...'
        );
        if (!loading) return;
        form.querySelector('[data-routine-error]').hidden=true;
        try {
        const result=await MeroApi.post('recurring/save',{...routine,revision:existingIndex<0?undefined:routines[existingIndex].revision});
        routines.splice(0,routines.length,...result.data.routines);
        renderRoutines();
        dialog.close();
        if(routine.id)focusRoutineAction(routine.id);
        window.MeroToast.show(existingIndex < 0 ? 'Routine created successfully.' : 'Routine updated successfully.', 'success');MeroApi.emit('recurring:updated');
        } catch(error){const node=form.querySelector('[data-routine-error]');node.textContent=error.message;node.hidden=false;showOperationFailure(error);}
        finally{loading.finish();}
    });

    renderRoutines();
    updateSummary();
})();
