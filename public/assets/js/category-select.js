(() => {
    'use strict';

    const selectors = [...document.querySelectorAll('[data-category-select]')];
    const categoryIcons = new Map();
    const categoryIconTemplates = new Map();

    selectors.forEach((selector) => {
        selector.querySelectorAll('[data-category-option]').forEach((option) => {
            const name = option.getAttribute('data-value');
            const iconName = option.getAttribute('data-icon');
            const icon = option.querySelector('svg.icon');

            if (!name || !iconName || !(icon instanceof SVGElement)) {
                throw new Error('Category selector contains an invalid option.');
            }

            const existing = categoryIcons.get(name);

            if (existing && existing.name !== iconName) {
                throw new Error(`Category "${name}" has inconsistent icons.`);
            }

            if (!existing) {
                categoryIcons.set(name, { name: iconName, icon });
            }
        });
    });

    document.querySelectorAll('[data-category-icon-template]').forEach((template) => {
        const name = template.getAttribute('data-category-icon-template');
        const icon = template.querySelector('svg.icon');
        if (name && icon instanceof SVGElement) {
            categoryIconTemplates.set(name, icon);
        }
    });

    function selectorParts(selector) {
        const value = selector?.querySelector('[data-category-value]');
        const trigger = selector?.querySelector('[data-category-trigger]');
        const label = selector?.querySelector('[data-category-selected-label]');
        const selectedIcon = selector?.querySelector('[data-category-selected-icon]');
        const listbox = selector?.querySelector('[data-category-listbox]');
        const error = selector?.querySelector('.category-select__error');

        if (
            !(selector instanceof HTMLElement) ||
            !(value instanceof HTMLInputElement) ||
            !(trigger instanceof HTMLButtonElement) ||
            !(label instanceof HTMLElement) ||
            !(selectedIcon instanceof HTMLElement) ||
            !(listbox instanceof HTMLElement) ||
            !(error instanceof HTMLElement)
        ) {
            throw new Error('Category selector is missing required markup.');
        }

        return { value, trigger, label, selectedIcon, listbox, error };
    }

    function optionsFor(selector) {
        return [...selector.querySelectorAll('[data-category-option]')];
    }

    function setValue(selector, categoryName, notify = false) {
        const parts = selectorParts(selector);
        const options = optionsFor(selector);
        const selected = categoryName === ''
            ? null
            : options.find((option) => option.getAttribute('data-value') === categoryName);

        if (categoryName !== '' && !selected) {
            throw new Error(`Category "${categoryName}" is not available in this preview.`);
        }

        parts.value.value = categoryName;
        parts.label.textContent = categoryName || 'Select category';
        parts.label.classList.toggle('is-placeholder', categoryName === '');
        parts.trigger.setAttribute('aria-invalid', 'false');
        parts.error.hidden = true;
        parts.selectedIcon.replaceChildren();

        if (selected) {
            parts.selectedIcon.append(categoryIcons.get(categoryName).icon.cloneNode(true));
        }

        options.forEach((option) => {
            const isSelected = option === selected;
            option.setAttribute('aria-selected', String(isSelected));
            option.classList.toggle('is-selected', isSelected);
        });

        if (notify) {
            parts.value.dispatchEvent(new Event('input', { bubbles: true }));
            parts.value.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function setOptions(selector, categories) {
        const parts = selectorParts(selector);
        if (!Array.isArray(categories)) {
            throw new TypeError('Category data is invalid.');
        }
        const selectedValue = parts.value.value;
        const options = [{ name: 'Uncategorized', icon: 'layers' }, ...categories];
        const fragment = document.createDocumentFragment();
        options.forEach((category, index) => {
            if (!category || typeof category.name !== 'string' || typeof category.icon !== 'string') {
                throw new TypeError('Category data is invalid.');
            }
            const icon = categoryIconTemplates.get(category.icon);
            if (!icon) {
                throw new TypeError('Category icon is unavailable.');
            }
            categoryIcons.set(category.name, { name: category.icon, icon });
            const option = document.createElement('div');
            option.className = 'category-select__option';
            option.id = `${selector.id}-option-${index}`;
            option.setAttribute('role', 'option');
            option.setAttribute('tabindex', '-1');
            option.setAttribute('aria-selected', 'false');
            option.setAttribute('data-category-option', '');
            option.setAttribute('data-value', category.name);
            option.setAttribute('data-icon', category.icon);
            const iconWrapper = document.createElement('span');
            iconWrapper.className = 'category-select__option-icon';
            iconWrapper.setAttribute('aria-hidden', 'true');
            iconWrapper.append(icon.cloneNode(true));
            const label = document.createElement('span');
            label.textContent = category.name;
            option.append(iconWrapper, label);
            fragment.append(option);
        });
        parts.listbox.replaceChildren(fragment);
        setValue(selector, options.some((category) => category.name === selectedValue) ? selectedValue : '');
    }

    function close(selector, returnFocus = false) {
        const { trigger, listbox } = selectorParts(selector);
        listbox.hidden = true;
        listbox.style.removeProperty('top');
        listbox.style.removeProperty('left');
        listbox.style.removeProperty('width');
        listbox.style.removeProperty('max-height');
        trigger.setAttribute('aria-expanded', 'false');
        selector.classList.remove('is-open');

        if (returnFocus) {
            trigger.focus();
        }
    }

    function closeOthers(except) {
        selectors.forEach((selector) => {
            if (selector !== except && selector.classList.contains('is-open')) {
                close(selector);
            }
        });
    }

    function positionListbox(selector) {
        const { trigger, listbox } = selectorParts(selector);
        const triggerRect = trigger.getBoundingClientRect();
        const margin = 8;
        const gap = 4;
        const desiredHeight = Math.min(listbox.scrollHeight, 240);
        const spaceBelow = window.innerHeight - triggerRect.bottom - margin;
        const spaceAbove = triggerRect.top - margin;
        const opensAbove = spaceBelow < Math.min(desiredHeight, 160) && spaceAbove > spaceBelow;
        const availableSpace = opensAbove ? spaceAbove : spaceBelow;
        const maxHeight = Math.max(80, Math.min(desiredHeight, availableSpace - gap));
        const top = opensAbove
            ? Math.max(margin, triggerRect.top - maxHeight - gap)
            : Math.min(triggerRect.bottom + gap, window.innerHeight - maxHeight - margin);
        const left = Math.min(
            Math.max(margin, triggerRect.left),
            Math.max(margin, window.innerWidth - triggerRect.width - margin),
        );

        listbox.style.top = `${top}px`;
        listbox.style.left = `${left}px`;
        listbox.style.width = `${triggerRect.width}px`;
        listbox.style.maxHeight = `${maxHeight}px`;
    }

    function open(selector, firstOrLast = null) {
        closeOthers(selector);
        const { trigger, listbox, value } = selectorParts(selector);
        const options = optionsFor(selector);
        listbox.hidden = false;
        selector.classList.add('is-open');
        trigger.setAttribute('aria-expanded', 'true');
        positionListbox(selector);

        let activeOption = options.find((option) => option.getAttribute('data-value') === value.value);

        if (firstOrLast === 'first') {
            activeOption = options[0];
        } else if (firstOrLast === 'last') {
            activeOption = options[options.length - 1];
        }

        (activeOption || options[0]).focus();
    }

    function getValue(selector) {
        return selectorParts(selector).value.value;
    }

    function validate(selector) {
        const parts = selectorParts(selector);

        if (parts.value.value !== '') {
            return true;
        }

        parts.trigger.setAttribute('aria-invalid', 'true');
        parts.error.hidden = false;
        parts.trigger.focus();
        return false;
    }

    function getIconName(categoryName) {
        const category = categoryIcons.get(categoryName);

        if (!category) {
            throw new Error(`Category "${categoryName}" has no preview icon.`);
        }

        return category.name;
    }

    function createIcon(categoryName) {
        const category = categoryIcons.get(categoryName);

        if (!category) {
            throw new Error(`Category "${categoryName}" has no preview icon.`);
        }

        return category.icon.cloneNode(true);
    }

    selectors.forEach((selector) => {
        const { trigger, listbox, value } = selectorParts(selector);
        const form = selector.closest('form');

        setValue(selector, value.value);

        trigger.addEventListener('click', () => {
            if (selector.classList.contains('is-open')) {
                close(selector);
            } else {
                open(selector);
            }
        });

        trigger.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                open(selector, 'first');
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                open(selector, 'last');
            } else if (event.key === 'Escape' && selector.classList.contains('is-open')) {
                event.preventDefault();
                event.stopPropagation();
                close(selector, true);
            }
        });

        listbox.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) {
                return;
            }

            const option = event.target.closest('[data-category-option]');

            if (option && listbox.contains(option)) {
                setValue(selector, option.getAttribute('data-value'), true);
                close(selector, true);
            }
        });

        listbox.addEventListener('keydown', (event) => {
            const options = optionsFor(selector);
            const activeIndex = options.indexOf(document.activeElement);
            let nextIndex = activeIndex;

            if (event.key === 'ArrowDown') {
                nextIndex = (activeIndex + 1) % options.length;
            } else if (event.key === 'ArrowUp') {
                nextIndex = (activeIndex - 1 + options.length) % options.length;
            } else if (event.key === 'Home') {
                nextIndex = 0;
            } else if (event.key === 'End') {
                nextIndex = options.length - 1;
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(selector, true);
                return;
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                const activeOption = options[activeIndex];

                if (activeOption) {
                    setValue(selector, activeOption.getAttribute('data-value'), true);
                    close(selector, true);
                }

                return;
            } else {
                return;
            }

            event.preventDefault();
            options[nextIndex].focus();
        });

        selector.addEventListener('focusout', (event) => {
            if (event.relatedTarget instanceof Node && selector.contains(event.relatedTarget)) {
                return;
            }

            window.setTimeout(() => {
                if (!selector.contains(document.activeElement)) {
                    close(selector);
                }
            });
        });

        form?.addEventListener('reset', () => {
            window.setTimeout(() => setValue(selector, value.value));
        });
    });

    document.addEventListener('pointerdown', (event) => {
        if (!(event.target instanceof Node)) {
            return;
        }

        selectors.forEach((selector) => {
            if (selector.classList.contains('is-open') && !selector.contains(event.target)) {
                close(selector);
            }
        });
    });

    function repositionOpenSelectors() {
        selectors
            .filter((selector) => selector.classList.contains('is-open'))
            .forEach(positionListbox);
    }

    window.addEventListener('resize', repositionOpenSelectors);
    window.addEventListener('scroll', repositionOpenSelectors, true);

    window.MeroTaskCategorySelect = {
        createIcon,
        getIconName,
        getValue,
        setOptions,
        setValue,
        validate,
    };
})();
