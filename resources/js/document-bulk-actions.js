import { initRecipientPicker } from './recipient-picker';
import { rememberListReturn } from './document-list';

const controls = document.querySelector('[data-bulk-controls]');

if (controls) {
    const list = controls.closest('[data-document-list]');
    const boxes = [...list.querySelectorAll('[data-bulk-document]')];
    const selectAll = [...list.querySelectorAll('[data-bulk-select-all]')];
    const toolbar = controls.querySelector('[data-bulk-toolbar]');
    const count = controls.querySelector('[data-bulk-count]');
    const eligibility = controls.querySelector('#bulk-eligibility');
    const buttons = [...controls.querySelectorAll('[data-bulk-action]')];
    const dialog = controls.querySelector('[data-bulk-dialog]');
    const form = dialog.querySelector('form');
    const { reason, remarks, department_id: department, recipient_id: recipient } = form.elements;
    const destination = form.querySelector('[data-bulk-destination]');
    initRecipientPicker(form);
    const confirm = form.querySelector('[data-bulk-confirm]');
    const cancel = form.querySelector('[data-bulk-cancel]');
    const idle = form.querySelector('[data-bulk-confirm-label]');
    const busy = form.querySelector('[data-bulk-busy]');
    const error = form.querySelector('#bulk-dialog-error');
    const limit = Number(controls.dataset.batchLimit);
    let submission = null;
    let submitting = false;

    const selected = () => boxes.filter(box => box.checked);
    const label = amount => `${amount} ${amount === 1 ? 'document' : 'documents'} selected`;
    const allows = (box, action) => box.hasAttribute(`data-can-${action}`);

    function updateSelection() {
        const selection = selected();
        const amount = selection.length;
        for (const box of boxes) {
            box.closest('[data-document-row]').dataset.bulkSelected = String(box.checked);
        }
        for (const checkbox of selectAll) {
            checkbox.checked = amount > 0 && amount === boxes.length;
            checkbox.indeterminate = amount > 0 && amount < boxes.length;
        }
        const common = buttons.filter(button => amount > 0 && selection.every(box => allows(box, button.dataset.bulkAction)));
        for (const button of buttons) {
            button.closest('[data-bulk-action-option]').hidden = !common.includes(button);
            button.disabled = amount > limit || !common.includes(button);
        }
        let message = '';
        if (amount && !common.length) {
            message = 'No common routing action available.';
        } else if (amount > limit) {
            message = `Select at most ${limit} documents to process at once.`;
        }
        count.textContent = label(amount);
        toolbar.hidden = amount === 0;
        eligibility.textContent = message.trim();
        eligibility.hidden = !message;
    }

    function clearSelection() {
        for (const box of boxes) box.checked = false;
        updateSelection();
    }

    for (const box of boxes) {
        box.disabled = false;
        box.checked = box.hasAttribute('data-bulk-retry');
        box.addEventListener('change', updateSelection);
    }
    for (const checkbox of selectAll) {
        checkbox.disabled = false;
        checkbox.addEventListener('change', () => {
            for (const box of boxes) box.checked = checkbox.checked;
            updateSelection();
        });
    }
    controls.querySelector('[data-bulk-clear]').addEventListener('click', () => {
        clearSelection();
        selectAll.find(checkbox => checkbox.getClientRects().length > 0)?.focus();
    });
    list.querySelector('#document-search').addEventListener('input', clearSelection);
    list.addEventListener('document-list:navigating', clearSelection);
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        if (dialog.open) dialog.close();
        clearSelection();
    });
    updateSelection();

    function setError(message = '') {
        error.textContent = message;
        error.hidden = !message;
    }

    function updateConfirm() {
        confirm.disabled = submitting || (submission?.action === 'forward' && !recipient.value);
    }

    recipient.addEventListener('change', updateConfirm);

    function setProcessing(processing) {
        submitting = processing;
        form.setAttribute('aria-busy', String(processing));
        cancel.disabled = reason.readOnly = remarks.readOnly = processing;
        destination.disabled = processing || submission?.action !== 'forward';
        updateConfirm();
        idle.hidden = processing;
        busy.hidden = !processing;
    }

    for (const button of buttons) {
        button.addEventListener('click', () => {
            const action = button.dataset.bulkAction;
            const selection = selected();
            if (!selection.length || selection.length > limit || !selection.every(box => allows(box, action))) return;
            const verb = action[0].toUpperCase() + action.slice(1);
            submission = { endpoint: button.dataset.endpoint, action, selection };
            confirm.dataset.action = action;
            idle.textContent = `Confirm ${verb}`;
            dialog.querySelector('#bulk-dialog-title').textContent = `${verb} selected documents`;
            dialog.querySelector('#bulk-dialog-prompt').textContent = `Are you sure you want to ${action} the selected documents?`;
            dialog.querySelector('[data-bulk-dialog-count]').textContent = label(selection.length);
            dialog.querySelector('[data-bulk-preview]').replaceChildren(...selection.map(box => {
                const item = document.createElement('li');
                const tracking = document.createElement('strong');
                const title = document.createElement('span');
                item.className = 'py-2 [overflow-wrap:anywhere]';
                tracking.className = 'block text-xs text-blue-800';
                tracking.textContent = box.dataset.tracking;
                title.textContent = box.dataset.title;
                item.append(tracking, title);
                return item;
            }));
            reason.required = action === 'decline';
            reason.closest('[data-bulk-reason]').hidden = !reason.required;
            const showsRemarks = action === 'forward' || action === 'close';
            remarks.closest('[data-bulk-remarks]').hidden = !showsRemarks;
            remarks.labels[0].textContent = `${verb} remarks (optional)`;
            destination.hidden = destination.disabled = action !== 'forward';
            updateConfirm();
            setError();
            dialog.showModal();
            if (reason.required) reason.focus();
        });
    }

    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (submitting) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        submission = null;
        form.reset();
        department.dispatchEvent(new Event('change'));
        setProcessing(false);
        setError();
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!submission || confirm.disabled) return;
        const { endpoint, action, selection } = submission;
        setError();
        setProcessing(true);
        let redirecting = false;
        try {
            const payload = { documents: selection.map(box => box.value) };
            if (action === 'decline') payload.reason = reason.value;
            if (action === 'forward' || action === 'close') payload.remarks = remarks.value;
            if (action === 'forward') {
                payload.department_id = department.value;
                payload.recipient_id = recipient.value;
            }
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.elements._token.value,
                },
                body: JSON.stringify(payload),
            });
            const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : {};
            if (response.ok && result.redirect) {
                const destination = new URL(result.redirect, location.href);
                if (destination.origin !== location.origin) throw new Error('Unexpected redirect origin');
                rememberListReturn(list.dataset.viewer, destination.href, window.scrollY);
                redirecting = true;
                location.replace(destination.href);
                return;
            }
            const validation = response.status === 422 ? Object.values(result.errors ?? {}).flat()[0] : null;
            setError(validation ?? (response.status === 419
                ? 'Your session expired. Refresh the list and try again.'
                : 'The request could not be processed. Refresh the list before retrying.'));
        } catch {
            setError('The request could not be confirmed. Refresh the list before retrying.');
        } finally {
            if (!redirecting) setProcessing(false);
        }
    });
}
