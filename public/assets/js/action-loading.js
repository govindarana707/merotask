(() => {
    'use strict';

    function start(button, label) {
        if (!button || button.disabled || button.dataset.actionLoading === 'true') {
            return null;
        }

        const originalChildren = [...button.childNodes];
        const originalDisabled = button.disabled;
        const originalBusy = button.getAttribute('aria-busy');
        const originalWidth = button.style.width;
        const originalHeight = button.style.height;
        const bounds = button.getBoundingClientRect();

        if (bounds.width > 0) {
            button.style.width = `${bounds.width}px`;
        }
        if (bounds.height > 0) {
            button.style.height = `${bounds.height}px`;
        }

        const content = document.createElement('span');
        content.className = 'action-loading-content';
        const spinner = document.createElement('span');
        spinner.className = 'action-loading-spinner';
        spinner.setAttribute('aria-hidden', 'true');
        const text = document.createElement('span');
        text.className = 'action-loading-text';
        text.textContent = label;
        content.append(spinner, text);

        button.dataset.actionLoading = 'true';
        button.setAttribute('aria-busy', 'true');
        button.disabled = true;
        button.replaceChildren(content);

        let active = true;
        return {
            finish() {
                if (!active) {
                    return;
                }
                active = false;
                button.replaceChildren(...originalChildren);
                button.disabled = originalDisabled;
                button.style.width = originalWidth;
                button.style.height = originalHeight;
                delete button.dataset.actionLoading;
                if (originalBusy === null) {
                    button.removeAttribute('aria-busy');
                } else {
                    button.setAttribute('aria-busy', originalBusy);
                }
            },
        };
    }

    window.MeroActionLoading = Object.freeze({ start });
})();
