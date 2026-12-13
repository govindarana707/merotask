(() => {
    'use strict';

    const timeZone = 'Asia/Kathmandu';
    const dateElement = document.getElementById('nepal-date');
    const clockElement = document.getElementById('nepal-clock');
    const greetingElement = document.getElementById('greeting-text');
    const noticeElement = document.getElementById('demo-notice');
    const addTaskForm = document.getElementById('add-task-form');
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

    function closeOpenDropdowns(except = null) {
        document.querySelectorAll('.dropdown [data-dropdown-trigger][aria-expanded="true"]').forEach((trigger) => {
            const dropdown = trigger.closest('.dropdown');

            if (dropdown && dropdown !== except) {
                closeDropdown(dropdown);
            }
        });
    }

    function showDemoNotice(message) {
        noticeElement.textContent = message;
        noticeElement.classList.add('is-visible');
        window.clearTimeout(noticeTimeout);
        noticeTimeout = window.setTimeout(() => {
            noticeElement.classList.remove('is-visible');
        }, 5000);
    }

    updateClock();
    window.setInterval(updateClock, 1000);

    addTaskForm?.addEventListener('submit', (event) => {
        event.preventDefault();

        if (!addTaskForm.reportValidity()) {
            return;
        }

        addTaskForm.closest('dialog')?.close();
        addTaskForm.reset();
        showDemoNotice('Task and points are demo-only; nothing was saved.');
    });

    document.addEventListener('click', (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const dialogClose = target.closest('[data-close-dialog]');

        if (dialogClose) {
            dialogClose.closest('dialog')?.close();
            return;
        }

        const trigger = target.closest('[data-dropdown-trigger]');

        if (trigger) {
            const dropdown = trigger.closest('.dropdown');
            const panel = document.getElementById(trigger.getAttribute('aria-controls'));

            if (!dropdown || !panel) {
                return;
            }

            const shouldOpen = trigger.getAttribute('aria-expanded') !== 'true';
            closeOpenDropdowns(dropdown);
            trigger.setAttribute('aria-expanded', String(shouldOpen));
            panel.hidden = !shouldOpen;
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

            if (action === 'delete' && !window.confirm('This is a demo. No task will be deleted. Continue?')) {
                return;
            }

            const label = taskTitle ? `“${taskTitle}”` : 'This action';
            showDemoNotice(`${label}: ${action} is demo-only; nothing was saved.`);

            const dropdown = demoAction.closest('.dropdown');

            if (dropdown) {
                closeDropdown(dropdown, true);
            }

            return;
        }

        if (!target.closest('.dropdown')) {
            closeOpenDropdowns();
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

        const openTrigger = document.querySelector('.dropdown [data-dropdown-trigger][aria-expanded="true"]');

        if (openTrigger) {
            event.preventDefault();
            closeDropdown(openTrigger.closest('.dropdown'), true);
        }
    });
})();
