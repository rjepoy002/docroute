const list = document.querySelector('[data-document-list]');
const returnLinks = document.querySelectorAll('[data-document-list-return]');
const plainClick = event => event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;

function scrollKey(viewer, address) {
    const url = new URL(address, location.origin);
    url.searchParams.sort();
    let hash = 2166136261;
    for (const character of url.pathname + url.search) {
        hash = Math.imul(hash ^ character.charCodeAt(0), 16777619);
    }
    return `docroute-list:${viewer}:${hash}`;
}

export function rememberListReturn(viewer, address, offset) {
    const key = scrollKey(viewer, address);
    try {
        if (offset !== undefined) sessionStorage.setItem(key, String(offset));
        sessionStorage.setItem('docroute-list-return', key);
    } catch { /* Storage can be disabled. */ }
}

returnLinks.forEach(returnLink => returnLink.addEventListener('click', event => {
    if (!plainClick(event)) return;
    rememberListReturn(returnLink.dataset.viewer, returnLink.href);
}));

if (list) {
    const loading = list.querySelector('[data-list-loading]');
    const results = list.querySelector('[data-list-results]');
    const dialog = list.querySelector('#document-filters');
    const filterButton = list.querySelector('[data-open-document-filters]');
    const filterForm = dialog.querySelector('form');
    const key = scrollKey(list.dataset.viewer, location.href);
    let navigating = false;
    const filterSubmit = dialog.querySelector('[data-filter-submit]');

    function openFilters() {
        const search = list.querySelector('#document-search').value;
        filterForm.elements.search.value = search;
        const reset = dialog.querySelector('[data-reset-document-filters]');
        const resetUrl = new URL(reset.href);
        if (search) resetUrl.searchParams.set('search', search);
        else resetUrl.searchParams.delete('search');
        reset.href = resetUrl.href;
        dialog.showModal();
        document.documentElement.classList.add('overflow-hidden');
    }

    filterButton.addEventListener('click', openFilters);
    dialog.querySelectorAll('[data-cancel-document-filters]').forEach(button => {
        button.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => {
        filterForm.querySelectorAll('[data-applied-value]').forEach(element => { element.value = element.dataset.appliedValue; });
        document.documentElement.classList.remove('overflow-hidden');
        filterButton.focus();
    });
    if (dialog.hasAttribute('data-filter-errors')) openFilters();

    function beginNavigation(event) {
        if (navigating) {
            event.preventDefault();
            return;
        }
        navigating = true;
        list.dispatchEvent(new Event('document-list:navigating'));
        results.setAttribute('aria-busy', 'true');
        results.classList.add('opacity-60');
        loading.hidden = false;
    }

    list.addEventListener('submit', event => {
        if (!event.target.matches('[data-list-form]')) return;
        beginNavigation(event);
        if (event.target === filterForm && !event.defaultPrevented) {
            filterSubmit.textContent = 'Applying…';
            filterSubmit.disabled = true;
        }
    });
    list.querySelectorAll('[data-list-select]').forEach(select => {
        select.addEventListener('change', () => select.form.requestSubmit());
    });
    list.addEventListener('click', event => {
        if (!plainClick(event) || event.defaultPrevented) return;
        const target = event.target;
        const navigation = target.closest('[data-list-navigation], [data-list-pagination] a');
        if (navigation) {
            if (navigation.hasAttribute('data-list-refresh')) {
                try { sessionStorage.setItem('docroute-list-return', key); } catch { /* Storage can be disabled. */ }
            }
            beginNavigation(event);
            return;
        }
        const row = target.closest('[data-document-row]');
        if (!row || target.closest('a, button, input, select, textarea, label, summary, details, form, [contenteditable]')
            || !window.getSelection()?.isCollapsed) return;
        row.querySelector('[data-document-tracking]')?.click();
    });

    window.addEventListener('pagehide', () => {
        try { sessionStorage.setItem(key, String(window.scrollY)); } catch { /* Storage can be disabled. */ }
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted && navigating && dialog.open) dialog.close();
        navigating = false;
        filterSubmit.textContent = 'Apply filters';
        filterSubmit.disabled = false;
        loading.hidden = true;
        results.removeAttribute('aria-busy');
        results.classList.remove('opacity-60');
        const navigation = performance.getEntriesByType('navigation')[0]?.type;
        try {
            const returning = sessionStorage.getItem('docroute-list-return') === key;
            if (returning) sessionStorage.removeItem('docroute-list-return');
            if (!event.persisted && (returning || navigation === 'back_forward' || navigation === 'reload')) {
                const offset = Number(sessionStorage.getItem(key)) || 0;
                // Let layout and the browser's own history restoration finish first.
                requestAnimationFrame(() => requestAnimationFrame(() => {
                    if (returning || window.scrollY === 0) window.scrollTo(0, offset);
                }));
            }
        } catch { /* Native navigation still restores scroll where supported. */ }
    });
}
