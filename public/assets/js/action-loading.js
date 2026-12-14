(() => {
    'use strict';

    function start(button, label, options = {}) {
        if (!button || button.disabled || button.dataset.actionLoading === 'true') {
            return null;
        }

        const indicator = options.indicator || button;
        const originalChildren = [...indicator.childNodes];
        const originalDisabled = button.disabled;
        const originalBusy = button.getAttribute('aria-busy');
        const originalWidth = indicator.style.width;
        const originalHeight = indicator.style.height;
        const bounds = indicator.getBoundingClientRect();

        if (bounds.width > 0) {
            indicator.style.width = `${bounds.width}px`;
        }
        if (bounds.height > 0) {
            indicator.style.height = `${bounds.height}px`;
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
        indicator.replaceChildren(content);

        let active = true;
        return {
            finish() {
                if (!active) {
                    return;
                }
                active = false;
                indicator.replaceChildren(...originalChildren);
                button.disabled = originalDisabled;
                indicator.style.width = originalWidth;
                indicator.style.height = originalHeight;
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
