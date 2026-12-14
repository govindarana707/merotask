(() => {
    'use strict';
    const form = document.getElementById('auth-form');
    const feedback = document.getElementById('auth-feedback');
    const register = form.dataset.mode === 'register';
    const password = document.getElementById('password');
    const confirmation = document.getElementById('confirm-password');
    const showFeedback = (message) => {
        feedback.textContent = message;
        feedback.hidden = false;
    };
    if (!register) {
        const flash = document.querySelector('[data-auth-toast-flash]');
        if (flash) {
            window.MeroToast.show(flash.dataset.message, flash.dataset.type);
            flash.remove();
        }
    }
    const validate = (input) => {
        let message = '';
        if (!input.value.trim()) message = 'This field is required.';
        else if (input.type === 'email' && input.validity.typeMismatch) message = 'Enter a valid email address.';
        else if (register && input === password && input.value.length < 8) message = 'Use at least 8 characters.';
        else if (input === confirmation && input.value !== password.value) message = 'Passwords do not match.';
        const error = document.getElementById(input.id + '-error');
        error.textContent = message;
        error.hidden = !message;
        input.setAttribute('aria-invalid', String(Boolean(message)));
        return !message;
    };
    const fields = [...form.querySelectorAll('input[required]')];
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        feedback.hidden = true;
        const invalid = fields.filter(input => !validate(input));
        if (invalid.length) {
            invalid[0].focus();
            return;
        }
        const button = form.querySelector('[type="submit"]');
        if (button.disabled) return;
        button.disabled = true;
        try {
            const result = await MeroApi.post('auth/' + (register ? 'register' : 'login'), {
                email: document.getElementById('email').value,
                password: password.value,
                full_name: document.getElementById('full-name')?.value,
                password_confirmation: confirmation?.value
            });
            password.value = '';
            if (confirmation) confirmation.value = '';
            if (result.data.redirect) window.location.assign(result.data.redirect);
            else showFeedback(result.message);
        } catch (error) {
            if (register) {
                showFeedback(error.message || 'Something went wrong. Please try again.');
            } else if (error.code === 'AUTH_REJECTED') {
                window.MeroToast.show('Invalid email or password.', 'error');
            } else if (error.status === 0 || ['NETWORK_ERROR', 'REQUEST_TIMEOUT'].includes(error.code)) {
                window.MeroToast.show('Unable to connect. Please try again.', 'error');
            } else if (error.status >= 500 || ['AUTH_UNAVAILABLE', 'AUTH_VERIFICATION_UNAVAILABLE', 'INVALID_RESPONSE', 'UNEXPECTED_RESPONSE'].includes(error.code)) {
                window.MeroToast.show('Something went wrong. Please try again.', 'error');
            } else if (error.code === 'VALIDATION_ERROR') {
                showFeedback(error.message || 'Check the highlighted fields.');
            } else {
                window.MeroToast.show('Something went wrong. Please try again.', 'error');
            }
        } finally {
            button.disabled = false;
        }
    });
    fields.forEach(input => input.addEventListener('input', () => {
        feedback.hidden = true;
        if (input.getAttribute('aria-invalid') === 'true') validate(input);
        if (input === password && confirmation?.value) validate(confirmation);
    }));
    document.querySelectorAll('[data-password-toggle]').forEach(button => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        const label = document.querySelector('label[for="' + input.id + '"]').textContent.toLowerCase();
        button.addEventListener('click', () => {
            const visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-label', (visible ? 'Hide ' : 'Show ') + label);
            button.setAttribute('aria-pressed', String(visible));
        });
    });
    if (register) {
        const strength = document.getElementById('password-strength');
        password.addEventListener('input', () => {
            const value = password.value;
            const score = value.length >= 8 ? 1 + Number(/[a-z]/.test(value) && /[A-Z]/.test(value)) + Number(/\d/.test(value)) + Number(/[^a-zA-Z0-9]/.test(value)) : 0;
            strength.querySelector('meter').value = score;
            strength.querySelector('span').textContent = !value ? 'Use at least 8 characters.' : ['Too short', 'Weak', 'Fair', 'Good', 'Strong'][score];
        });
    }
    document.getElementById('forgot-password')?.addEventListener('click', () => {
        showFeedback('Password recovery is not available in this UI preview.');
    });
    form.querySelector('fieldset').disabled = false;
})();
