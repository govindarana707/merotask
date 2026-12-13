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
    const title = document.getElementById('routine-dialog-title');
    const submitButton = document.querySelector('[data-save-routine]');
    const searchInput = document.querySelector('[data-routine-search]');
    const statusFilter = document.querySelector('[data-status-filter]');
    const emptyState = document.querySelector('[data-routine-empty]');
    const filterEmptyState = document.querySelector('[data-filter-empty]');
    const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    const dateFormatter = new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Kathmandu',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
    let activeFrequency = 'all';
    let noticeTimeout;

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
    }

    function createRoutineRow(routine) {
        const row = element('article', 'recurring-row');
        row.dataset.routineId = routine.id;
        row.dataset.frequency = routine.frequency;
        row.dataset.status = routine.active ? 'active' : 'paused';
        row.dataset.search = `${routine.name} ${routine.category}`.toLocaleLowerCase();

        const main = element('div', 'recurring-row__main');
        const titleLine = element('div', 'recurring-row__title-line');
        titleLine.append(element('h3', 'recurring-row__name', routine.name));
        const status = element('span', `recurring-status recurring-status--${routine.active ? 'active' : 'paused'}`, routine.active ? 'Active' : 'Paused');
        titleLine.append(status);
        main.append(titleLine);
        const priority = routine.priority.charAt(0).toLocaleUpperCase() + routine.priority.slice(1);
        main.append(element('p', 'recurring-row__category', `${routine.category} · ${priority} priority`));
        if (routine.description) {
            main.append(element('p', 'recurring-row__description', routine.description));
        }
        main.append(element('p', 'recurring-row__schedule', recurrenceSummary(routine)));

        const details = element('dl', 'recurring-row__details');
        const detailsItems = [
            ['Next', routine.nextOccurrence ? formatDate(routine.nextOccurrence) : 'Not set'],
            ['Due time', routine.dueTime ? formatTime(routine.dueTime) : 'Not set'],
            ['Reward', `${Number(routine.completionReward).toLocaleString()} LP`, 'recurring-points--reward'],
            ['Penalty', `${Number(routine.failurePenalty).toLocaleString()} LP`, 'recurring-points--penalty'],
        ];
        detailsItems.forEach(([label, value, valueClass = '']) => {
            const item = element('div', 'recurring-row__detail');
            item.append(element('dt', '', label));
            item.append(element('dd', valueClass, value));
            details.append(item);
        });

        const actions = element('div', 'recurring-row__actions');
        const editButton = element('button', 'button button--neutral', 'Edit');
        editButton.type = 'button';
        editButton.dataset.routineAction = 'edit';
        editButton.setAttribute('aria-label', `Edit ${routine.name}`);
        const pauseButton = element('button', 'button button--neutral', routine.active ? 'Pause' : 'Resume');
        pauseButton.type = 'button';
        pauseButton.dataset.routineAction = 'toggle';
        pauseButton.setAttribute('aria-label', `${routine.active ? 'Pause' : 'Resume'} ${routine.name}`);
        const archiveButton = element('button', 'button button--text-danger', 'Archive');
        archiveButton.type = 'button';
        archiveButton.dataset.routineAction = 'archive';
        archiveButton.setAttribute('aria-label', `Archive ${routine.name}`);
        actions.append(editButton, pauseButton, archiveButton);

        row.append(main, details, actions);
        return row;
    }

    function renderRoutines() {
        const query = searchInput.value.trim().toLocaleLowerCase();
        const status = statusFilter.value;
        const visible = routines.filter((routine) => {
            const statusMatches = status === 'all' || (status === 'active') === routine.active;
            return (activeFrequency === 'all' || routine.frequency === activeFrequency)
                && statusMatches
                && `${routine.name} ${routine.category}`.toLocaleLowerCase().includes(query);
        });
        list.replaceChildren(...visible.map(createRoutineRow));
        emptyState.hidden = routines.length !== 0;
        filterEmptyState.hidden = routines.length === 0 || visible.length !== 0;
        updateCounters();
    }

    function focusRoutineAction(id, action) {
        const row = [...list.querySelectorAll('[data-routine-id]')]
            .find((item) => item.dataset.routineId === id);
        const button = row?.querySelector(`[data-routine-action="${action}"]`);
        (button || document.querySelector('[data-open-routine-dialog]')).focus();
    }

    function resetForm() {
        form.reset();
        form.elements.routine_id.value = '';
        form.elements.frequency.value = 'daily';
        form.elements.startDate.value = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Kathmandu',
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
            submitButton.textContent = 'Update preview';
            form.elements.routine_id.value = routine.id;
            form.elements.name.value = routine.name;
            form.elements.description.value = routine.description;
            form.elements.category.value = routine.category;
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
            submitButton.textContent = 'Add preview routine';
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

    function showNotice(message) {
        const notice = document.querySelector('[data-routine-notice]');
        notice.textContent = message;
        notice.hidden = false;
        window.clearTimeout(noticeTimeout);
        noticeTimeout = window.setTimeout(() => {
            notice.hidden = true;
        }, 5000);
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
        return form.reportValidity();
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

    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-routine-action]');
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
            openEditor(routine);
        } else if (button.dataset.routineAction === 'toggle') {
            routine.active = !routine.active;
            renderRoutines();
            focusRoutineAction(routine.id, 'toggle');
            showNotice(`Preview routine ${routine.active ? 'resumed' : 'paused'}; no data was saved.`);
        } else if (window.confirm(`Archive “${routine.name}” from this preview? No saved data will be changed.`)) {
            routines.splice(routineIndex, 1);
            renderRoutines();
            const nextRoutine = routines[Math.min(routineIndex, routines.length - 1)];
            if (nextRoutine) {
                focusRoutineAction(nextRoutine.id, 'edit');
            } else {
                document.querySelector('[data-open-routine-dialog]').focus();
            }
            showNotice('Preview routine removed from this page only; no data was saved.');
        }
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!validateForm()) {
            return;
        }
        const routineId = form.elements.routine_id.value;
        const routine = readFormRoutine(routineId || `preview-${Date.now()}`);
        const existingIndex = routines.findIndex((item) => item.id === routineId);
        if (existingIndex < 0) {
            routines.unshift(routine);
        } else {
            routines[existingIndex] = routine;
        }
        renderRoutines();
        dialog.close();
        focusRoutineAction(routine.id, 'edit');
        showNotice('Preview updated for this page only; no task or points data was saved.');
    });

    renderRoutines();
    updateSummary();
})();
