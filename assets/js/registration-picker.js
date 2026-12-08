(() => {
    const template = document.getElementById('registration-picker-template');
    if (!template) return;

    document.querySelectorAll('select.registration-select:not([data-validate="question"])').forEach(select => {
        const picker = template.content.firstElementChild.cloneNode(true);
        const trigger = picker.querySelector('.registration-picker__trigger');
        const display = picker.querySelector('.registration-picker__value');
        const panel = picker.querySelector('.registration-picker__panel');
        const search = picker.querySelector('.registration-picker__search');
        const list = picker.querySelector('.registration-picker__options');
        const empty = picker.querySelector('.registration-picker__empty');
        const label = select.labels[0];
        const fieldName = select.dataset.label || 'options';
        let options = [];
        let activeIndex = -1;

        trigger.id = select.id + '-picker-trigger';
        display.id = select.id + '-picker-value';
        list.id = select.id + '-picker-options';
        trigger.setAttribute('aria-controls', list.id);
        search.setAttribute('aria-controls', list.id);
        search.setAttribute('aria-label', 'Search ' + fieldName.toLowerCase());
        list.setAttribute('aria-label', fieldName);
        if (label) {
            label.id ||= select.id + '-picker-label';
            label.htmlFor = trigger.id;
            trigger.setAttribute('aria-labelledby', label.id + ' ' + display.id);
        }

        select.before(picker);
        picker.prepend(select);
        select.hidden = true;

        const sync = () => {
            display.textContent = select.selectedOptions[0]?.textContent || 'Select an option';
            const hasValue = select.selectedIndex > 0;
            trigger.classList.toggle('registration-picker__trigger--prompt', !hasValue);
            trigger.disabled = select.disabled || select.options.length <= 1;
            trigger.classList.toggle('is-invalid', select.classList.contains('is-invalid'));
            for (const attribute of ['aria-invalid', 'aria-describedby']) {
                const value = select.getAttribute(attribute);
                if (value) trigger.setAttribute(attribute, value);
                else trigger.removeAttribute(attribute);
            }
            if (trigger.disabled && !panel.hidden) close();
            else if (!panel.hidden) render();
        };

        const setActive = (index, scroll = true) => {
            options[activeIndex]?.classList.remove('is-active');
            activeIndex = index;
            const option = options[index];
            if (!option) {
                search.removeAttribute('aria-activedescendant');
                return;
            }
            option.classList.add('is-active');
            search.setAttribute('aria-activedescendant', option.id);
            if (scroll) option.scrollIntoView({ block: 'nearest' });
        };

        const render = () => {
            const query = search.value.trim().toLocaleLowerCase();
            list.replaceChildren();
            options = [];
            activeIndex = -1;
            search.removeAttribute('aria-activedescendant');
            const addOption = (source, container) => {
                const isPrompt = source.index === 0;
                const text = isPrompt ? 'Clear selection' : source.textContent.trim();
                if (source.disabled || (isPrompt && (!select.value || select.selectedIndex === 0))) return;
                const searchable = text + ' ' + (source.parentElement.label || '');
                if (!searchable.toLocaleLowerCase().includes(query)) return;
                const option = document.createElement('div');
                option.id = list.id + '-' + source.index;
                option.className = 'registration-picker__option';
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', String(source.selected));
                option.dataset.index = source.index;
                option.textContent = text;
                container.append(option);
                options.push(option);
            };
            for (const child of select.children) {
                if (child.tagName === 'OPTGROUP') {
                    if (child.disabled) continue;
                    const group = document.createElement('div');
                    group.setAttribute('role', 'group');
                    group.setAttribute('aria-label', child.label);
                    const heading = document.createElement('div');
                    heading.className = 'registration-picker__group-label';
                    heading.setAttribute('aria-hidden', 'true');
                    heading.textContent = child.label;
                    group.append(heading);
                    for (const source of child.children) addOption(source, group);
                    if (group.children.length > 1) list.append(group);
                } else {
                    addOption(child, list);
                }
            }
            empty.hidden = options.length > 0;
        };

        const close = (restoreFocus = false) => {
            panel.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            search.setAttribute('aria-expanded', 'false');
            search.removeAttribute('aria-activedescendant');
            if (restoreFocus) trigger.focus();
        };

        const open = () => {
            panel.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            search.setAttribute('aria-expanded', 'true');
            search.value = '';
            render();
            search.focus({ preventScroll: true });
            const selected = options.findIndex(option => option.getAttribute('aria-selected') === 'true');
            if (selected >= 0) setActive(selected);
        };

        const choose = option => {
            if (!option) return;
            select.selectedIndex = Number(option.dataset.index);
            select.dispatchEvent(new Event('change', { bubbles: true }));
            close(true);
        };

        trigger.addEventListener('click', () => panel.hidden ? open() : close());
        trigger.addEventListener('keydown', event => {
            if (!['ArrowDown', 'ArrowUp'].includes(event.key) || !panel.hidden) return;
            event.preventDefault();
            open();
            if (activeIndex < 0) setActive(event.key === 'ArrowDown' ? 0 : options.length - 1);
        });
        search.addEventListener('input', () => {
            render();
            list.scrollTop = 0;
        });
        search.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                close(true);
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (!options.length) return;
                const step = event.key === 'ArrowDown' ? 1 : -1;
                const next = activeIndex < 0 ? (step > 0 ? 0 : options.length - 1)
                    : Math.min(options.length - 1, Math.max(0, activeIndex + step));
                setActive(next);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                choose(options[activeIndex] || (options.length === 1 ? options[0] : null));
            }
        });
        list.addEventListener('mousedown', event => {
            if (event.target.closest('[role="option"]')) event.preventDefault();
        });
        list.addEventListener('click', event => choose(event.target.closest('[role="option"]')));
        picker.addEventListener('focusout', event => {
            if (!picker.contains(event.relatedTarget)) close();
        });
        document.addEventListener('pointerdown', event => {
            if (!panel.hidden && !picker.contains(event.target)) close();
        });
        select.addEventListener('change', sync);
        new MutationObserver(sync).observe(select, {
            childList: true,
            attributes: true,
            attributeFilter: ['disabled', 'class', 'aria-invalid', 'aria-describedby']
        });
        sync();
    });
})();
