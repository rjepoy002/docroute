const dialog = document.querySelector('[data-profile-settings]');
if (dialog) {
    const form = dialog.querySelector('[data-profile-settings-form]');
    const legacyPicker = dialog.querySelector('[data-legacy-picker]');
    const legacySuggestions = dialog.querySelector('#profile-legacy-suggestions');
    let suggestionRequest;
    legacyPicker?.addEventListener('click', async event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        suggestionRequest?.abort();
        suggestionRequest = new AbortController();
        const {signal} = suggestionRequest;
        const url = new URL(legacyPicker.href);
        url.searchParams.set('inline', '1');
        legacySuggestions.hidden = false;
        legacySuggestions.setAttribute('aria-busy', 'true');
        legacySuggestions.textContent = 'Loading suggested accounts?';
        legacyPicker.setAttribute('aria-expanded', 'true');
        try {
            const response = await fetch(url, {signal});
            if (response.redirected || !response.ok) throw new Error('Could not load suggestions');
            const html = await response.text();
            if (signal.aborted) return;
            legacySuggestions.innerHTML = html;
            if (dialog.open) legacySuggestions.querySelector('select')?.focus();
        } catch {
            if (!signal.aborted) location.assign(legacyPicker.href);
        } finally {
            if (!signal.aborted) legacySuggestions.removeAttribute('aria-busy');
        }
    });
    const fields = ['first_name', 'last_name', 'middle_initial'];
    const initial = JSON.parse(dialog.dataset.values);
    fields.forEach(key => { form.elements[key].value = initial[key] || ''; });
    const values = () => Object.fromEntries(fields.map(key => [key, form.elements[key].value]));
    let baseline = JSON.stringify(values());
    let busy = false;
    let opener;
    const message = dialog.querySelector('[data-profile-message]');
    const clearErrors = () => {
        message.textContent = '';
        fields.forEach(key => {
            form.elements[key].removeAttribute('aria-invalid');
            dialog.querySelector(`[data-field-error="${key}"]`).textContent = '';
        });
    };
    const open = trigger => {
        opener = trigger?.closest('details')?.querySelector('summary')
            || (trigger?.closest('#application-sidebar') ? document.querySelector('header details summary') : trigger);
        trigger?.closest('details')?.removeAttribute('open');
        if (!dialog.open) dialog.showModal();
        form.elements.first_name.focus();
    };
    const close = () => {
        if (busy) return;
        if (JSON.stringify(values()) !== baseline && !window.confirm('Discard your unsaved profile changes?')) return;
        const saved = JSON.parse(baseline);
        fields.forEach(key => { form.elements[key].value = saved[key]; });
        clearErrors();
        dialog.close();
        opener?.focus();
    };
    document.querySelectorAll('[data-open-profile]').forEach(trigger => trigger.addEventListener('click', event => {
        event.preventDefault();
        open(trigger);
    }));
    dialog.querySelectorAll('[data-profile-close]').forEach(button => button.addEventListener('click', close));
    dialog.addEventListener('cancel', event => { event.preventDefault(); close(); });
    window.addEventListener('beforeunload', event => {
        if (JSON.stringify(values()) !== baseline) { event.preventDefault(); event.returnValue = ''; }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        clearErrors();
        const submit = form.querySelector('[type=submit]');
        submit.disabled = true;
        submit.textContent = 'Saving...';
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(form.action, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value},
                body: new FormData(form),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                message.textContent = response.status === 422 ? 'Please correct the highlighted fields.' : 'Your profile could not be saved. Check your connection or sign in again, then retry.';
                let firstError;
                fields.forEach(key => {
                    if (result.errors?.[key]) {
                        form.elements[key].setAttribute('aria-invalid', 'true');
                        dialog.querySelector(`[data-field-error="${key}"]`).textContent = result.errors[key][0];
                        firstError ??= form.elements[key];
                    }
                });
                firstError?.focus();
                return;
            }
            if (typeof result.display_name !== 'string') throw new Error('Invalid response');
            document.querySelectorAll('[data-current-user-name]').forEach(node => { node.textContent = result.display_name; });
            document.querySelectorAll('[data-profile-initials]').forEach(node => node.replaceChildren(result.display_name.slice(0, 1).toUpperCase()));
            fields.forEach(key => {
                form.elements[key].value = form.elements[key].value.trim();
            });
            form.elements.middle_initial.value = form.elements.middle_initial.value.replace(/\.$/, '').toUpperCase();
            baseline = JSON.stringify(values());
            if (legacySuggestions) {
                suggestionRequest?.abort();
                legacySuggestions.replaceChildren();
                legacySuggestions.hidden = true;
                legacySuggestions.removeAttribute('aria-busy');
                legacyPicker.setAttribute('aria-expanded', 'false');
            }
            dialog.close();
            opener?.focus();
            const notice = document.querySelector('[data-profile-success]');
            notice.textContent = result.message;
            notice.hidden = false;
            window.setTimeout(() => { notice.hidden = true; }, 6000);
        } catch {
            message.textContent = 'Your profile could not be saved. Your changes are still here; please try again.';
        } finally {
            busy = false;
            submit.disabled = false;
            submit.textContent = 'Save Changes';
            form.removeAttribute('aria-busy');
        }
    });
    if (new URLSearchParams(location.search).get('profile') === 'settings' || dialog.querySelector('[data-reopen-transition]')) {
        open(document.querySelector('[data-open-profile]'));
        if (dialog.querySelector('[data-reopen-transition]')) {
            (dialog.querySelector('#transition-code') || dialog.querySelector('#transition-email'))?.focus();
        }
        const url = new URL(location.href);
        url.searchParams.delete('profile');
        history.replaceState(history.state, '', url);
    }
}

const unlinkDialog = document.querySelector('[data-unlink-records]');
const unlinkOpener = document.querySelector('[data-open-unlink-records]');
if (unlinkDialog && unlinkOpener) {
    const confirmation = unlinkDialog.querySelector('[name=unlink_confirmation]');
    const form = confirmation.form;
    const submit = form.querySelector('[type=submit]');
    const reset = () => {
        confirmation.value = '';
        submit.disabled = true;
        submit.textContent = 'Unlink Records';
        form.removeAttribute('aria-busy');
    };
    unlinkOpener.addEventListener('click', () => {
        reset();
        unlinkDialog.showModal();
        confirmation.focus();
    });
    confirmation.addEventListener('input', () => {
        submit.disabled = confirmation.value !== 'UNLINK';
    });
    form.addEventListener('submit', event => {
        if (confirmation.value !== 'UNLINK' || form.hasAttribute('aria-busy')) {
            event.preventDefault();
            return;
        }
        submit.disabled = true;
        submit.textContent = 'Unlinking...';
        form.setAttribute('aria-busy', 'true');
    });
    unlinkDialog.querySelector('[data-cancel-unlink]').addEventListener('click', () => unlinkDialog.close());
    unlinkDialog.addEventListener('close', () => {
        reset();
        unlinkOpener.focus();
    });
}
window.addEventListener('pageshow', event => {
    if (event.persisted && document.querySelector('[data-profile-settings]')) location.reload();
});
