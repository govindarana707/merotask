(() => {
    'use strict';
    const buttons = [...document.querySelectorAll('[data-settings-section]')];
    const forms = [...document.querySelectorAll('[data-settings-form]')];
    const category = window.MeroTaskCategorySelect;
    const photoInput = document.getElementById('settings-photo');
    const preview = document.getElementById('settings-photo-preview');
    const initial = document.getElementById('settings-initial');
    const photoError = document.getElementById('settings-photo-error');
    const removePhoto = document.getElementById('settings-remove-photo');
    let photo = '', photoSequence = 0;
    const baselines = new Map();
    const snapshot = (form) => ({ values: Object.fromEntries(new FormData(form)), ...(form.dataset.settingsForm === 'profile' ? {photo} : {}) });
    const dirty = (form) => JSON.stringify(snapshot(form)) !== JSON.stringify(baselines.get(form));

    function update(form) {
        const changed = dirty(form);
        const key = form.dataset.settingsForm;
        const button = buttons.find((item) => item.dataset.settingsSection === key);
        button.querySelector('[data-dirty-dot]').hidden = !changed;
        button.setAttribute('aria-label', `${button.querySelector('span').textContent}${changed ? ', unsaved changes' : ''}`);
        form.closest('.settings-panel').querySelector('[data-dirty-label]').hidden = !changed;
        form.querySelector('[type="submit"]').disabled = !changed;
        form.querySelector('[data-discard]').disabled = !changed;
    }

    function showPhoto(url) {
        if (photo && photo !== url && photo !== baselines.get(profile)?.photo) URL.revokeObjectURL(photo);
        photo = url;
        preview.hidden = !url;
        initial.hidden = Boolean(url);
        if (url) preview.src = url; else preview.removeAttribute('src');
        removePhoto.hidden = !url;
    }

    function selectSection(button) {
        buttons.forEach((item) => {
            const selected = item === button;
            item.setAttribute('aria-pressed', String(selected));
            document.getElementById(item.getAttribute('aria-controls')).hidden = !selected;
        });
        document.getElementById(button.getAttribute('aria-controls')).querySelector('h2').focus();
    }
    buttons.forEach((button) => button.addEventListener('click', () => selectSection(button)));

    forms.forEach((form) => {
        baselines.set(form, snapshot(form));
        const feedback = form.querySelector('[data-feedback]');
        const changed = () => { feedback.textContent = ''; update(form); };
        form.addEventListener('input', (event) => {
            if (event.target.id === 'settings-name') {
                event.target.setCustomValidity('');
                initial.textContent = event.target.value.trim().charAt(0).toUpperCase() || 'G';
            }
            changed();
        });
        form.addEventListener('change', changed);
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const name = form.querySelector('[name="name"]');
            if (name) name.setCustomValidity(name.value.trim() ? '' : 'Enter your name.');
            const selector = form.querySelector('[data-category-select]');
            if (!form.reportValidity() || (selector && !category.validate(selector))) return;
            if (name) name.value = name.value.trim();
            if (form.dataset.settingsForm === 'profile') {
                const previous = baselines.get(form).photo;
                if (previous && previous !== photo) URL.revokeObjectURL(previous);
            }
            baselines.set(form, snapshot(form));
            feedback.textContent = 'Preview changes applied for this page only. Nothing was saved to an account.';
            update(form);
        });
        form.querySelector('[data-discard]').addEventListener('click', () => {
            const baseline = baselines.get(form);
            for (const field of form.elements) {
                if (!field.name || field.type === 'file') continue;
                if (field.type === 'checkbox') field.checked = Object.hasOwn(baseline.values, field.name);
                else field.value = baseline.values[field.name] ?? '';
                field.setCustomValidity?.('');
            }
            const selector = form.querySelector('[data-category-select]');
            if (selector) category.setValue(selector, baseline.values.default_category);
            if (form.dataset.settingsForm === 'profile') {
                photoSequence++; photoInput.value = ''; photoError.hidden = true; showPhoto(baseline.photo);
                initial.textContent = baseline.values.name.trim().charAt(0).toUpperCase() || 'G';
            }
            feedback.textContent = 'Unsaved preview changes discarded.';
            update(form);
        });
        update(form);
    });

    const profile = forms.find((form) => form.dataset.settingsForm === 'profile');
    photoInput.addEventListener('change', () => {
        const sequence = ++photoSequence;
        const file = photoInput.files[0];
        photoError.hidden = true;
        if (!file) return;
        if (!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
            photoError.textContent = 'Choose a JPG, PNG or WebP image up to 2 MB.';
            photoError.hidden = false; photoInput.value = ''; return;
        }
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => {
            if (sequence !== photoSequence) { URL.revokeObjectURL(url); return; }
            showPhoto(url); profile.querySelector('[data-feedback]').textContent = ''; update(profile);
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            if (sequence !== photoSequence) return;
            photoError.textContent = 'This file is not a readable image.'; photoError.hidden = false; photoInput.value = '';
        };
        image.src = url;
    });
    removePhoto.addEventListener('click', () => {
        photoSequence++; photoInput.value = ''; photoError.hidden = true; showPhoto('');
        profile.querySelector('[data-feedback]').textContent = ''; update(profile);
    });
    window.addEventListener('beforeunload', (event) => {
        if (forms.some(dirty)) { event.preventDefault(); event.returnValue = ''; }
    });
    window.addEventListener('pageshow', (event) => { if (event.persisted) window.location.reload(); });
})();
