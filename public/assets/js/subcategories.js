(() => {
    'use strict';
    const seed = JSON.parse(document.querySelector('[data-subcategory-seed]').textContent);
    if (!seed.available) return;
    let items = seed.items;
    let categories = JSON.parse(document.querySelector('[data-category-seed]').textContent);
    const list = document.querySelector('[data-category-list]');
    const dialog = document.getElementById('subcategory-dialog');
    const deleteDialog = document.getElementById('subcategory-delete-dialog');
    const form = document.getElementById('subcategory-form');
    const input = document.getElementById('subcategory-name');
    const error = document.getElementById('subcategory-error');
    const deleteButton = document.getElementById('subcategory-delete-confirm');
    const expanded = new Set();
    let editing = null;
    let pendingDelete = null;
    let busy = false;
    let returnParent = null;

    function button(text, action, id) {
        const control = document.createElement('button');
        control.type = 'button';
        control.className = 'button button--neutral';
        control.textContent = text;
        control.dataset.subcategoryAction = action;
        control.dataset.id = id;
        return control;
    }
    function render() {
        list.querySelectorAll('[data-subcategory-row], [data-subcategory-toggle]').forEach(node => node.remove());
        list.querySelectorAll('[data-category-row]').forEach(row => {
            const category = categories[Number(row.dataset.categoryIndex)];
            if (!category) return;
            const children = items.filter(item => item.category_id === category.id);
            const toggle = button(`${children.length} subcategories`, 'toggle', category.id);
            toggle.className = 'subcategory-toggle';
            toggle.dataset.subcategoryToggle = '';
            toggle.setAttribute('aria-label', `Subcategories under ${category.name}: ${children.length}`);
            toggle.setAttribute('aria-expanded', String(expanded.has(category.id)));
            toggle.setAttribute('aria-controls', `subcategories-${category.id}`);
            row.querySelector('.category-name-cell').append(toggle);
            const childRow = document.createElement('tr');
            childRow.dataset.subcategoryRow = '';
            childRow.id = `subcategories-${category.id}`;
            childRow.hidden = !expanded.has(category.id);
            const cell = document.createElement('td');
            cell.colSpan = 2;
            const panel = document.createElement('div');
            panel.className = 'subcategory-panel';
            const heading = document.createElement('div');
            heading.className = 'subcategory-heading';
            const label = document.createElement('strong');
            label.textContent = `Subcategories under ${category.name}`;
            heading.append(label, button('Add Subcategory', 'add', category.id));
            panel.append(heading);
            if (!children.length) {
                const empty = document.createElement('p');
                empty.textContent = 'No subcategories yet.';
                panel.append(empty);
            }
            children.forEach(item => {
                const entry = document.createElement('div');
                entry.className = 'subcategory-entry';
                const name = document.createElement('span');
                name.textContent = item.name;
                const actions = document.createElement('div');
                actions.className = 'category-row-actions';
                const edit = button('Edit', 'edit', item.id);
                const remove = button('Delete', 'delete', item.id);
                edit.setAttribute('aria-label', `Edit subcategory ${item.name}`);
                remove.setAttribute('aria-label', `Delete subcategory ${item.name}`);
                actions.append(edit, remove);
                entry.append(name, actions);
                panel.append(entry);
            });
            cell.append(panel);
            childRow.append(cell);
            row.after(childRow);
        });
    }
    function setError(message = '') {
        error.textContent = message;
        error.hidden = !message;
        input.setAttribute('aria-invalid', String(Boolean(message)));
    }
    function lock(activeButton, label, target) {
        const loading = MeroActionLoading.start(activeButton, label);
        if (!loading) return null;
        busy = true;
        const controls = [...target.querySelectorAll('button, input')].filter(control => control !== activeButton);
        const states = controls.map(control => control.disabled);
        controls.forEach(control => { control.disabled = true; });
        return () => {
            controls.forEach((control, index) => { control.disabled = states[index]; });
            loading.finish(); busy = false;
        };
    }
    list.addEventListener('click', event => {
        const control = event.target.closest('[data-subcategory-action]');
        if (!control || busy) return;
        const {subcategoryAction: action, id} = control.dataset;
        if (action === 'toggle') {
            if (expanded.has(id)) expanded.delete(id); else expanded.add(id);
            control.setAttribute('aria-expanded', String(expanded.has(id)));
            document.getElementById(`subcategories-${id}`).hidden = !expanded.has(id);
            return;
        }
        const item = action === 'add' ? null : items.find(child => child.id === id);
        const parent = action === 'add' ? categories.find(category => category.id === id)
            : categories.find(category => category.id === item?.category_id);
        if (!parent) return;
        returnParent = parent.id;
        if (action === 'delete') {
            pendingDelete = item;
            document.getElementById('subcategory-delete-copy').textContent = `Delete “${item.name}”? Subcategories used by tasks or recurring tasks cannot be deleted.`;
            deleteDialog.showModal();
            deleteDialog.querySelector('[data-subcategory-cancel]').focus();
        } else {
            editing = {category_id: parent.id, id: item?.id ?? null};
            form.reset(); setError();
            input.value = item?.name ?? '';
            document.getElementById('subcategory-dialog-title').textContent = item ? 'Edit Subcategory' : 'Add Subcategory';
            document.getElementById('subcategory-parent').textContent = `Category: ${parent.name}`;
            dialog.showModal(); input.focus();
        }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || !editing) return;
        const name = input.value.trim().replace(/\s+/g, ' ');
        if (!name || Array.from(name).length > 60) { setError('Enter a name of up to 60 characters.'); input.focus(); return; }
        if (items.some(item => item.category_id === editing.category_id && item.id !== editing.id && item.name.toLowerCase() === name.toLowerCase())) {
            setError('A subcategory with this name already exists under this category.'); input.focus(); return;
        }
        setError();
        const finish = lock(form.querySelector('[type="submit"]'), 'Saving...', dialog);
        if (!finish) return;
        try {
            const result = await MeroApi.post('subcategories/save', {...editing, name});
            const saved = result.data.subcategory;
            items = items.filter(item => item.id !== saved.id).concat(saved).sort((a,b) => a.name.localeCompare(b.name));
            expanded.add(saved.category_id); render(); dialog.close();
            MeroToast.show('Subcategory saved successfully.', 'success');
            MeroApi.emit('subcategory:updated');
        } catch (failure) { setError(failure.message); MeroToast.show(failure.message || 'Unable to save subcategory.', 'error'); }
        finally { finish(); }
    });
    deleteButton.addEventListener('click', async () => {
        if (busy || !pendingDelete) return;
        const finish = lock(deleteButton, 'Deleting...', deleteDialog);
        if (!finish) return;
        try {
            await MeroApi.post('subcategories/delete', {id: pendingDelete.id, category_id: pendingDelete.category_id});
            items = items.filter(item => item.id !== pendingDelete.id);
            render(); deleteDialog.close();
            MeroToast.show('Subcategory deleted successfully.', 'success');
            MeroApi.emit('subcategory:updated');
        } catch (failure) { MeroToast.show(failure.message || 'Unable to delete subcategory.', 'error'); }
        finally { finish(); }
    });
    input.addEventListener('input', () => setError());
    [dialog, deleteDialog].forEach(modal => {
        modal.querySelectorAll('[data-subcategory-cancel]').forEach(control => control.addEventListener('click', () => { if (!busy) modal.close(); }));
        modal.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
        modal.addEventListener('close', () => {
            list.querySelector(`[data-subcategory-toggle][data-id="${returnParent}"]`)?.focus();
            editing = null; pendingDelete = null; setError();
        });
    });
    document.addEventListener('categories:rendered', event => { categories = event.detail.categories; render(); });
    render();
})();
