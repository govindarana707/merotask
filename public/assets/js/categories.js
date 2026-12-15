(() => {
    'use strict';

    const seedElement = document.querySelector('[data-category-seed]');
    const categoryList = document.querySelector('[data-category-list]');
    const categoryCount = document.querySelector('[data-category-count]');
    const emptyState = document.querySelector('[data-category-empty]');
    const feedback = document.querySelector('[data-category-feedback]');
    const addButton = document.querySelector('[data-open-category-dialog]');
    const categoryDialog = document.getElementById('category-dialog');
    const categoryForm = document.getElementById('category-form');
    const categoryNameInput = document.getElementById('category-name');
    const nameError = document.getElementById('category-name-error');
    const dialogTitle = document.getElementById('category-dialog-title');
    const submitButton = document.querySelector('[data-category-submit]');
    const iconPicker = document.querySelector('[data-icon-picker]');
    const iconChoices = [...document.querySelectorAll('[data-icon-choice]')];
    const previewIcon = document.querySelector('[data-category-preview-icon]');
    const previewName = document.querySelector('[data-category-preview-name]');
    const deleteDialog = document.getElementById('category-delete-dialog');
    const deleteCopy = document.querySelector('[data-delete-category-copy]');
    const confirmDeleteButton = document.querySelector('[data-confirm-delete-category]');
    const iconTemplates = new Map(
        [...document.querySelectorAll('[data-category-icon-template]')].map((template) => [
            template.getAttribute('data-category-icon-template'),
            template,
        ]),
    );

    if (
        !(seedElement instanceof HTMLScriptElement) ||
        !(categoryList instanceof HTMLTableSectionElement) ||
        !(categoryCount instanceof HTMLElement) ||
        !(emptyState instanceof HTMLElement) ||
        !(feedback instanceof HTMLElement) ||
        !(addButton instanceof HTMLButtonElement) ||
        !(categoryDialog instanceof HTMLDialogElement) ||
        !(deleteDialog instanceof HTMLDialogElement) ||
        !(categoryForm instanceof HTMLFormElement) ||
        !(categoryNameInput instanceof HTMLInputElement) ||
        !(nameError instanceof HTMLElement) ||
        !(dialogTitle instanceof HTMLElement) ||
        !(submitButton instanceof HTMLButtonElement) ||
        !(iconPicker instanceof HTMLElement) ||
        !(previewIcon instanceof HTMLElement) ||
        !(previewName instanceof HTMLElement) ||
        !(deleteCopy instanceof HTMLElement) ||
        !(confirmDeleteButton instanceof HTMLButtonElement)
    ) {
        throw new Error('Category Management page is missing required markup.');
    }

    let categories = JSON.parse(seedElement.textContent);

    if (
        !Array.isArray(categories) ||
        categories.some((category) => typeof category.name !== 'string' || typeof category.icon !== 'string') ||
        iconChoices.length === 0
    ) {
        throw new Error('Category Management page has invalid preview data.');
    }

    let editingIndex = null;
    let pendingDeleteIndex = null;
    let selectedIcon = iconChoices[0]?.getAttribute('data-icon-choice') ?? '';
    const pendingCategoryOperations = new Set();

    function lockDialogControls(dialog, activeButton) {
        const controls = [...dialog.querySelectorAll('button, input')]
            .filter((control) => control !== activeButton);
        const previousStates = new Map(controls.map((control) => [control, control.disabled]));
        controls.forEach((control) => { control.disabled = true; });
        return () => previousStates.forEach((disabled, control) => {
            if (control.isConnected) control.disabled = disabled;
        });
    }

    function hasPendingDialogAction(dialog) {
        return dialog.querySelector('[data-action-loading="true"]') !== null;
    }

    function normalizeName(value) {
        return value.trim().replace(/\s+/g, ' ');
    }

    function iconTemplate(iconName) {
        const template = iconTemplates.get(iconName);

        if (!(template instanceof HTMLTemplateElement)) {
            throw new Error(`Missing category icon template: ${iconName}`);
        }

        return template.content.cloneNode(true);
    }

    function setNameError(message) {
        nameError.textContent = message;
        nameError.hidden = message === '';

        if (message) {
            categoryNameInput.setAttribute('aria-invalid', 'true');
        } else {
            categoryNameInput.removeAttribute('aria-invalid');
        }
    }

    function showCategoryFailure(failure, operation) {
        const status = Number(failure?.status || 0);
        const networkOrServerError = status === 0 || status >= 500
            || ['NETWORK_ERROR', 'REQUEST_TIMEOUT', 'INVALID_RESPONSE', 'UNEXPECTED_RESPONSE'].includes(failure?.code);
        if (operation === 'delete' && (failure?.code === 'CATEGORY_IN_USE' || /in use/i.test(failure?.message || ''))) {
            window.MeroToast.show(failure.message || 'Category deletion is blocked because it is in use.', 'error');
            return;
        }
        if (operation === 'save' && (failure?.code === 'CATEGORY_CONFLICT' || /category.*already exists/i.test(failure?.message || ''))) {
            window.MeroToast.show('A category with this name already exists.', 'error');
            return;
        }
        window.MeroToast.show(
            networkOrServerError ? 'Network or server error.'
                : (failure?.message ? `Category operation failed: ${failure.message}` : 'Category operation failed.'),
            'error'
        );
    }

    function updatePreview() {
        const name = normalizeName(categoryNameInput.value);
        previewName.textContent = name || 'Category name';
        previewIcon.replaceChildren(iconTemplate(selectedIcon));
    }

    function setSelectedIcon(iconName, moveFocus = false) {
        selectedIcon = iconName;

        iconChoices.forEach((choice) => {
            const isSelected = choice.getAttribute('data-icon-choice') === selectedIcon;
            choice.setAttribute('aria-checked', String(isSelected));
            choice.tabIndex = isSelected ? 0 : -1;
            choice.classList.toggle('is-selected', isSelected);
        });

        if (moveFocus) {
            iconChoices.find((choice) => choice.getAttribute('data-icon-choice') === selectedIcon)?.focus();
        }

        updatePreview();
    }

    function createActionButton(action, categoryName, iconName, label) {
        const button = document.createElement('button');
        button.className = `category-icon-button${action === 'delete' ? ' category-icon-button--danger' : ''}`;
        button.type = 'button';
        button.setAttribute('data-category-action', action);
        button.setAttribute('aria-label', `${label} ${categoryName}`);
        button.append(iconTemplate(iconName));

        return button;
    }

    function createCategoryRow(category, index) {
        const row = document.createElement('tr');
        row.setAttribute('data-category-row', '');
        row.setAttribute('data-category-index', String(index));

        const categoryCell = document.createElement('td');
        const nameCell = document.createElement('div');
        nameCell.className = 'category-name-cell';

        const iconTile = document.createElement('span');
        iconTile.className = 'category-icon-tile';
        iconTile.append(iconTemplate(category.icon));

        const name = document.createElement('span');
        name.className = 'category-name';
        name.textContent = category.name;
        nameCell.append(iconTile, name);
        categoryCell.append(nameCell);

        const actionsCell = document.createElement('td');
        const actions = document.createElement('div');
        actions.className = 'category-row-actions';
        actions.append(
            createActionButton('edit', category.name, 'edit', 'Edit'),
            createActionButton('delete', category.name, 'trash', 'Delete'),
        );
        actionsCell.append(actions);
        row.append(categoryCell, actionsCell);

        return row;
    }

    function renderCategories() {
        categoryList.replaceChildren(...categories.map(createCategoryRow));
        categoryCount.textContent = String(categories.length);
        emptyState.hidden = categories.length > 0;
        document.dispatchEvent(new CustomEvent('categories:rendered',{detail:{categories}}));
    }

    function focusCategoryAction(index) {
        const action = categoryList.querySelector(
            `[data-category-index="${index}"] [data-category-action="edit"]`,
        );

        if (action instanceof HTMLButtonElement) {
            action.focus();
        } else {
            addButton?.focus();
        }
    }

    function openEditor(index = null) {
        editingIndex = index;
        categoryForm.reset();
        setNameError('');

        if (editingIndex === null) {
            dialogTitle.textContent = 'Add Category';
            submitButton.textContent = 'Add Category';
            categoryNameInput.value = '';
            setSelectedIcon(iconChoices[0]?.getAttribute('data-icon-choice') ?? '');
        } else {
            const category = categories[editingIndex];

            if (!category) {
                throw new Error('The selected category is no longer available.');
            }

            dialogTitle.textContent = 'Edit Category';
            submitButton.textContent = 'Save Changes';
            categoryNameInput.value = category.name;
            setSelectedIcon(category.icon);
        }

        updatePreview();
        categoryDialog.showModal();
        categoryNameInput.focus();
    }

    function validateCategoryName() {
        const name = normalizeName(categoryNameInput.value);

        if (!name) {
            setNameError('Category name is required.');
            return null;
        }

        const normalizedName = name.toLowerCase();
        const duplicate = categories.some(
            (category, index) => index !== editingIndex && category.name.toLowerCase() === normalizedName,
        );

        if (duplicate) {
            setNameError('A category with this name already exists.');
            window.MeroToast.show('A category with this name already exists.', 'error');
            return null;
        }

        setNameError('');
        categoryNameInput.value = name;

        return name;
    }

    addButton?.addEventListener('click', () => openEditor());

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const cancelButton = event.target.closest('[data-cancel-category-dialog]');

        if (cancelButton) {
            categoryDialog.close();
            return;
        }

        const cancelDeleteButton = event.target.closest('[data-cancel-delete-category]');

        if (cancelDeleteButton) {
            deleteDialog.close();
            return;
        }

        const iconChoice = event.target.closest('[data-icon-choice]');

        if (iconChoice instanceof HTMLButtonElement && iconPicker.contains(iconChoice)) {
            setSelectedIcon(iconChoice.getAttribute('data-icon-choice') ?? '', true);
            return;
        }

        const actionButton = event.target.closest('[data-category-action]');

        if (!(actionButton instanceof HTMLButtonElement) || !categoryList.contains(actionButton)) {
            return;
        }

        const row = actionButton.closest('[data-category-row]');
        const index = Number(row?.getAttribute('data-category-index'));

        if (!Number.isInteger(index) || index < 0 || index >= categories.length) {
            return;
        }
        if (pendingCategoryOperations.has(categories[index].id)) {
            return;
        }

        if (actionButton.getAttribute('data-category-action') === 'edit') {
            openEditor(index);
            return;
        }

        pendingDeleteIndex = index;
        deleteCopy.textContent = `Delete “${categories[index].name}”? Its tasks will become uncategorized.`;
        deleteDialog.showModal();
    });

    categoryNameInput.addEventListener('input', () => {
        setNameError('');
        updatePreview();
    });

    iconPicker.addEventListener('keydown', (event) => {
        const currentIndex = iconChoices.findIndex((choice) => choice.getAttribute('data-icon-choice') === selectedIcon);
        let nextIndex = currentIndex;

        if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
            nextIndex = (currentIndex + 1) % iconChoices.length;
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
            nextIndex = (currentIndex - 1 + iconChoices.length) % iconChoices.length;
        } else if (event.key === 'Home') {
            nextIndex = 0;
        } else if (event.key === 'End') {
            nextIndex = iconChoices.length - 1;
        } else {
            return;
        }

        event.preventDefault();
        setSelectedIcon(iconChoices[nextIndex].getAttribute('data-icon-choice'), true);
    });

    categoryForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const name = validateCategoryName();

        if (name === null) {
            categoryNameInput.focus();
            return;
        }

        const creating = editingIndex === null;
        const categoryId = creating ? null : categories[editingIndex]?.id;
        if (categoryId && pendingCategoryOperations.has(categoryId)) return;
        const loading = window.MeroActionLoading.start(
            submitButton,
            creating ? 'Adding category...' : 'Saving changes...'
        );
        if (!loading) return;
        const restoreDialogControls = lockDialogControls(categoryDialog, submitButton);
        if (categoryId) pendingCategoryOperations.add(categoryId);
        try {
            const result = await MeroApi.post('categories/save', {name, icon:selectedIcon,
                id: editingIndex === null ? null : categories[editingIndex].id});
            categories = result.data.categories;
            renderCategories();
            feedback.textContent = `${name} saved.`;
            window.MeroToast.show(creating ? 'Category added successfully.' : 'Category updated successfully.', 'success');
            MeroApi.emit('category:updated');
            categoryDialog.close();
            focusCategoryAction(Math.max(0, categories.findIndex(item => item.name === name)));
        } catch (error) {
            setNameError(error.message);
            showCategoryFailure(error, 'save');
        } finally {
            loading.finish();
            restoreDialogControls();
            if (categoryId) pendingCategoryOperations.delete(categoryId);
        }
    });

    confirmDeleteButton.addEventListener('click', async () => {
        if (pendingDeleteIndex === null) {
            return;
        }

        const removedCategory = categories[pendingDeleteIndex];

        if (!removedCategory) {
            throw new Error('The selected category is no longer available.');
        }

        const focusIndex = Math.min(pendingDeleteIndex, categories.length - 2);
        if (pendingCategoryOperations.has(removedCategory.id)) return;
        const loading = window.MeroActionLoading.start(confirmDeleteButton, 'Deleting category...');
        if (!loading) return;
        const restoreDialogControls = lockDialogControls(deleteDialog, confirmDeleteButton);
        pendingCategoryOperations.add(removedCategory.id);
        try {
        const result = await MeroApi.post('categories/delete', {id:removedCategory.id});
        categories = result.data.categories;
        pendingDeleteIndex = null;
        renderCategories();
        feedback.textContent = `${removedCategory.name} deleted. Its tasks are now uncategorized.`;
        window.MeroToast.show('Category deleted successfully.', 'success');
        MeroApi.emit('category:updated');

        deleteDialog.close();

        if (categories.length === 0) {
            addButton?.focus();
        } else {
            focusCategoryAction(Math.max(0, focusIndex));
        }
        } catch (error) {
            feedback.textContent = error.message;
            showCategoryFailure(error, 'delete');
        }
        finally {
            loading.finish();
            restoreDialogControls();
            pendingCategoryOperations.delete(removedCategory.id);
        }
    });

    categoryDialog.addEventListener('close', () => {
        editingIndex = null;
        setNameError('');
    });

    deleteDialog.addEventListener('close', () => {
        pendingDeleteIndex = null;
    });

    [categoryDialog, deleteDialog].forEach((dialog) => {
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                if (hasPendingDialogAction(dialog)) return;
                dialog.close();
            }
        });
    });

    renderCategories();
})();
