export function initRecipientPicker(form) {
    const department = form.elements.department_id;
    const selectedId = form.elements.recipient_id;
    const picker = form.querySelector('[data-recipient-picker]');
    const input = picker.querySelector('[role="combobox"]');
    const toggle = picker.querySelector('[data-recipient-toggle]');
    const popup = picker.querySelector('[data-recipient-popup]');
    const list = picker.querySelector('[role="listbox"]');
    const supportsPopover = typeof popup.showPopover === 'function';
    if (!supportsPopover) popup.removeAttribute('popover');

    const viewport = window.visualViewport;
    const empty = picker.querySelector('[data-recipient-empty]');
    const employees = Array.from(picker.querySelector('[data-recipient-options]').content.children, option => ({
        id: option.value,
        name: option.textContent,
        department: option.dataset.department,
    }));
    let eligible = [];
    let matches = [];
    let active = -1;

    function close() {
        if (supportsPopover && !popup.hidden) popup.hidePopover();
        popup.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    }

    function position() {
        if (popup.hidden) return;

        const bounds = input.getBoundingClientRect();
        const top = viewport?.offsetTop ?? 0;
        const bottom = top + (viewport?.height ?? document.documentElement.clientHeight);
        const above = bounds.top - top - 8;
        const below = bottom - bounds.bottom - 8;
        const openAbove = below < 224 && above > below;
        popup.style.width = `${bounds.width}px`;
        popup.style.left = `${bounds.left}px`;
        list.style.maxHeight = `${Math.max(0, Math.min(224, openAbove ? above : below))}px`;
        popup.style.top = `${openAbove ? bounds.top - popup.offsetHeight - 4 : bounds.bottom + 4}px`;
    }

    function open(search = '') {
        if (input.disabled) return;

        const query = search.trim().toLocaleLowerCase();
        matches = eligible.filter(employee => employee.name.toLocaleLowerCase().includes(query));
        list.replaceChildren(...matches.map((employee, index) => {
            const option = document.createElement('li');
            option.id = list.id + '-' + employee.id;
            option.dataset.index = index;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', String(employee.id === selectedId.value));
            option.className = 'flex min-h-11 cursor-pointer items-center px-3 py-2 text-sm text-slate-900 hover:bg-slate-100 aria-selected:bg-blue-50 data-[active=true]:bg-slate-200 [overflow-wrap:anywhere]';
            option.textContent = employee.name;
            return option;
        }));
        active = -1;
        list.scrollTop = 0;
        list.hidden = matches.length === 0;
        empty.hidden = matches.length > 0;
        if (popup.hidden) {
            popup.hidden = false;
            if (supportsPopover) popup.showPopover();
        }
        position();
        input.setAttribute('aria-expanded', 'true');
        input.removeAttribute('aria-activedescendant');
    }

    function setSelectedId(id) {
        selectedId.value = id;
        selectedId.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function select(employee) {
        setSelectedId(employee?.id ?? '');
        input.value = employee?.name ?? '';
        input.setCustomValidity('');
        close();
    }

    function reset(departmentId, oldRecipientId = '') {
        eligible = employees.filter(employee => employee.department === departmentId);
        input.disabled = toggle.disabled = !departmentId;
        input.placeholder = departmentId ? 'Search or select recipient...' : 'Select a department first';
        select(eligible.find(employee => employee.id === oldRecipientId));
    }

    department.addEventListener('change', () => reset(department.value));
    input.addEventListener('click', () => {
        if (popup.hidden) open(selectedId.value ? '' : input.value);
    });
    input.addEventListener('input', () => {
        setSelectedId('');
        input.setCustomValidity(input.value ? 'Select a recipient from the list.' : '');
        open(input.value);
    });
    toggle.addEventListener('click', () => {
        input.focus({ preventScroll: true });
        if (popup.hidden) open(selectedId.value ? '' : input.value);
        else close();
    });
    list.addEventListener('mousedown', event => {
        if (event.target.closest('[data-index]')) event.preventDefault();
    });
    list.addEventListener('click', event => {
        const option = event.target.closest('[data-index]');
        if (!option) return;

        select(matches[Number(option.dataset.index)]);
        input.focus({ preventScroll: true });
    });
    document.addEventListener('click', event => {
        if (!picker.contains(event.target)) close();
    });
    picker.addEventListener('focusout', event => {
        if (event.relatedTarget && !picker.contains(event.relatedTarget)) close();
    });
    input.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Tab') {
            close();
        } else if (event.key === 'Escape' && !popup.hidden) {
            event.preventDefault();
            close();
        } else if (event.key === 'Enter' && !popup.hidden) {
            event.preventDefault();
            if (active >= 0) select(matches[active]);
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (popup.hidden) open(selectedId.value ? '' : input.value);
            if (!matches.length) return;

            const down = event.key === 'ArrowDown';
            active = active < 0 ? (down ? 0 : matches.length - 1)
                : Math.max(0, Math.min(matches.length - 1, active + (down ? 1 : -1)));
            Array.from(list.children).forEach((option, index) => {
                option.dataset.active = String(index === active);
            });
            const option = list.children[active];
            input.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        }
    });
    window.addEventListener('resize', position);
    window.addEventListener('scroll', position, true);
    viewport?.addEventListener('resize', position);
    viewport?.addEventListener('scroll', position);
    form.closest('dialog')?.addEventListener('close', close);
    reset(department.value, selectedId.dataset.selected);
    return input;
}
