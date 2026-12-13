(function (root) {
    'use strict';

    var activeForms = new WeakSet();
    var buttonStates = new WeakMap();
    var componentStates = new WeakMap();
    var toastRegion = null;

    function setButtonLoading(button, loading) {
        if (!button) {
            return;
        }

        if (loading) {
            if (buttonStates.has(button)) {
                return;
            }

            var indicator = document.createElement('span');
            indicator.className = 'async-button-indicator';
            indicator.setAttribute('aria-hidden', 'true');
            button.appendChild(indicator);
            buttonStates.set(button, {
                disabled: button.disabled,
                ariaBusy: button.getAttribute('aria-busy'),
                hadLoadingClass: button.classList.contains('is-loading'),
                indicator: indicator
            });
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.classList.add('is-loading');
            return;
        }

        var state = buttonStates.get(button);
        if (!state) {
            return;
        }

        state.indicator.remove();
        button.disabled = state.disabled;
        if (state.ariaBusy === null) {
            button.removeAttribute('aria-busy');
        } else {
            button.setAttribute('aria-busy', state.ariaBusy);
        }
        button.classList.toggle('is-loading', state.hadLoadingClass);
        buttonStates.delete(button);
    }

    async function withButtonLoading(button, operation) {
        if (!button || button.disabled || buttonStates.has(button)) {
            return { duplicate: true };
        }

        setButtonLoading(button, true);
        try {
            return { duplicate: false, value: await operation() };
        } finally {
            setButtonLoading(button, false);
        }
    }

    async function withFormSubmission(form, operation) {
        if (!form || activeForms.has(form)) {
            return { duplicate: true };
        }

        activeForms.add(form);
        var submitButtons = Array.prototype.filter.call(form.elements, function (element) {
            return element.matches('button[type="submit"], input[type="submit"], button:not([type])');
        });
        var previousDisabled = submitButtons.map(function (button) {
            return button.disabled;
        });
        var previousAriaBusy = form.getAttribute('aria-busy');

        form.setAttribute('aria-busy', 'true');
        submitButtons.forEach(function (button) {
            button.disabled = true;
        });

        try {
            return { duplicate: false, value: await operation() };
        } finally {
            submitButtons.forEach(function (button, index) {
                button.disabled = previousDisabled[index];
            });
            if (previousAriaBusy === null) {
                form.removeAttribute('aria-busy');
            } else {
                form.setAttribute('aria-busy', previousAriaBusy);
            }
            activeForms.delete(form);
        }
    }

    function ensureToastRegion() {
        if (toastRegion && toastRegion.isConnected) {
            return toastRegion;
        }

        toastRegion = document.getElementById('app-toast-region');
        if (!toastRegion) {
            toastRegion = document.createElement('div');
            toastRegion.id = 'app-toast-region';
            toastRegion.className = 'app-toast-region';
            toastRegion.setAttribute('aria-live', 'polite');
            toastRegion.setAttribute('aria-relevant', 'additions');
            document.body.appendChild(toastRegion);
        }
        return toastRegion;
    }

    function showToast(message, type) {
        var toast = document.createElement('div');
        toast.className = 'app-toast app-toast--' + (type === 'error' ? 'error' : 'info');
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

        var text = document.createElement('span');
        text.textContent = String(message);
        toast.appendChild(text);

        var dismiss = document.createElement('button');
        dismiss.type = 'button';
        dismiss.className = 'app-toast-dismiss';
        dismiss.setAttribute('aria-label', 'Dismiss notification');
        dismiss.textContent = 'x';
        dismiss.addEventListener('click', function () {
            toast.remove();
        });
        toast.appendChild(dismiss);

        var region = ensureToastRegion();
        region.appendChild(toast);
        root.setTimeout(function () {
            toast.remove();
        }, 6000);
        return toast;
    }

    function clearFieldErrors(form) {
        if (!form) {
            return;
        }

        form.querySelectorAll('.api-field-error').forEach(function (error) {
            error.remove();
        });
        form.querySelectorAll('[aria-invalid="true"]').forEach(function (control) {
            control.removeAttribute('aria-invalid');
            var errorId = control.getAttribute('data-api-error-id');
            if (errorId) {
                var describedBy = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (id) {
                    return id && id !== errorId;
                });
                if (describedBy.length) {
                    control.setAttribute('aria-describedby', describedBy.join(' '));
                } else {
                    control.removeAttribute('aria-describedby');
                }
                control.removeAttribute('data-api-error-id');
            }
        });
    }

    function showFieldErrors(form, errors) {
        if (!form) {
            return false;
        }

        clearFieldErrors(form);
        var formId = form.id || 'form';
        var found = false;

        Object.keys(errors || {}).forEach(function (name) {
            var messages = Array.isArray(errors[name]) ? errors[name] : [errors[name]];
            var control = Array.prototype.find.call(form.elements, function (element) {
                return element.name === name;
            });
            if (!control || !messages.length) {
                return;
            }

            found = true;
            var safeId = (formId + '-' + name).replace(/[^a-zA-Z0-9_-]/g, '-');
            var errorId = 'api-error-' + safeId;
            var hint = document.createElement('p');
            hint.id = errorId;
            hint.className = 'api-field-error';
            hint.textContent = messages.map(String).join(' ');
            control.setAttribute('aria-invalid', 'true');
            control.setAttribute('data-api-error-id', errorId);
            var describedBy = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            describedBy.push(errorId);
            control.setAttribute('aria-describedby', describedBy.join(' '));
            control.insertAdjacentElement('afterend', hint);
        });

        if (found) {
            var firstInvalid = form.querySelector('[aria-invalid="true"]');
            if (firstInvalid) {
                firstInvalid.focus();
            }
        }
        return found;
    }

    function showRequestError(error, form) {
        var fieldErrorsShown = form && error && error.errors
            ? showFieldErrors(form, error.errors)
            : false;

        if (!fieldErrorsShown) {
            showToast(
                error && typeof error.message === 'string'
                    ? error.message
                    : 'The request could not be completed. Please try again.',
                'error'
            );
        }

        return fieldErrorsShown;
    }

    function setComponentLoading(element, loading, message) {
        if (!element) {
            return;
        }

        var state = componentStates.get(element);
        if (loading) {
            if (!state) {
                var indicator = document.createElement('span');
                indicator.className = 'async-component-loading';
                indicator.setAttribute('role', 'status');
                indicator.setAttribute('aria-live', 'polite');
                var spinner = document.createElement('span');
                spinner.className = 'async-component-indicator';
                spinner.setAttribute('aria-hidden', 'true');
                var label = document.createElement('span');
                indicator.appendChild(spinner);
                indicator.appendChild(label);
                element.appendChild(indicator);
                state = {
                    ariaBusy: element.getAttribute('aria-busy'),
                    hadLoadingClass: element.classList.contains('is-loading'),
                    indicator: indicator,
                    label: label
                };
                componentStates.set(element, state);
            }
            state.label.textContent = message ? String(message) : 'Loading...';
            element.setAttribute('aria-busy', 'true');
            element.classList.add('is-loading');
            return;
        }

        if (!state) {
            return;
        }

        state.indicator.remove();
        if (state.ariaBusy === null) {
            element.removeAttribute('aria-busy');
        } else {
            element.setAttribute('aria-busy', state.ariaBusy);
        }
        element.classList.toggle('is-loading', state.hadLoadingClass);
        componentStates.delete(element);
    }

    function renderEmptyState(container, title, message) {
        var state = document.createElement('div');
        state.className = 'async-empty-state';
        state.setAttribute('role', 'status');
        var heading = document.createElement('strong');
        heading.textContent = String(title);
        var description = document.createElement('p');
        description.textContent = String(message);
        state.appendChild(heading);
        state.appendChild(description);
        container.replaceChildren(state);
        return state;
    }

    function renderLoadError(container, message, retry) {
        var state = document.createElement('div');
        state.className = 'async-load-error';
        state.setAttribute('role', 'alert');
        var description = document.createElement('p');
        description.textContent = String(message);
        state.appendChild(description);

        if (typeof retry === 'function') {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'button button--neutral';
            button.textContent = 'Retry';
            button.addEventListener('click', retry);
            state.appendChild(button);
        }

        container.replaceChildren(state);
        return state;
    }

    root.MeroUi = {
        setButtonLoading: setButtonLoading,
        withButtonLoading: withButtonLoading,
        withFormSubmission: withFormSubmission,
        showToast: showToast,
        clearFieldErrors: clearFieldErrors,
        showFieldErrors: showFieldErrors,
        showRequestError: showRequestError,
        setComponentLoading: setComponentLoading,
        renderEmptyState: renderEmptyState,
        renderLoadError: renderLoadError
    };
}(typeof window !== 'undefined' ? window : globalThis));
