import { initRecipientPicker } from './recipient-picker';

const dialogs = document.querySelectorAll('[data-routing-dialog]');
let activeDialog;
let trigger;
let submitting = false;

function openDialog(dialog, button) {
    if (!dialog || activeDialog?.open || submitting) return;
    activeDialog = dialog;
    trigger = button;
    dialog.showModal();
    document.documentElement.classList.add('overflow-hidden');
    requestAnimationFrame(() => {
        const focus = dialog.querySelector('[aria-invalid="true"]:enabled')
            ?? dialog.querySelector('[autofocus]:enabled, select:enabled, textarea:enabled');
        focus?.focus();
    });
}

function setSubmitting(dialog, busy) {
    submitting = busy;
    if (busy) dialog.setAttribute('closedby', 'none');
    else dialog.removeAttribute('closedby');
    dialog.querySelector('[data-routing-form]').setAttribute('aria-busy', String(busy));
    dialog.querySelectorAll('[data-routing-cancel]').forEach(button => { button.disabled = busy; });
    const form = dialog.querySelector('[data-routing-form]');
    form.querySelector('[data-routing-submit]').disabled = busy || (form.elements.recipient_id && !form.elements.recipient_id.value);
    dialog.querySelector('[data-routing-idle]').hidden = busy;
    dialog.querySelector('[data-routing-busy-label]').hidden = !busy;
}

document.addEventListener('keydown', event => {
    if (activeDialog && submitting && event.key === 'Escape') {
        event.preventDefault();
    }
}, true);

function buttonFor(dialog) {
    return document.querySelector(`[data-routing-open="${dialog.id}"]`);
}

document.querySelectorAll('[data-routing-open]').forEach(button => {
    button.addEventListener('click', () => openDialog(document.getElementById(button.dataset.routingOpen), button));
});

dialogs.forEach(dialog => {
    const form = dialog.querySelector('[data-routing-form]');
    const recipient = form.elements.recipient_id;
    if (recipient) {
        const submit = form.querySelector('[data-routing-submit]');
        recipient.addEventListener('change', () => { submit.disabled = submitting || !recipient.value; });
        initRecipientPicker(form);
    }
    dialog.querySelectorAll('[data-routing-cancel]').forEach(button => {
        button.addEventListener('click', () => { if (!submitting) dialog.close(); });
    });
    dialog.addEventListener('cancel', event => { if (submitting) event.preventDefault(); });
    dialog.addEventListener('click', event => {
        if (event.target === dialog && !submitting) dialog.close();
    });
    dialog.addEventListener('close', () => {
        dialog.querySelectorAll('[data-routing-reset]').forEach(field => {
            field.value = field.dataset.routingReset;
            field.dispatchEvent(new Event('change', { bubbles: true }));
        });
        if (activeDialog !== dialog) return;
        document.documentElement.classList.remove('overflow-hidden');
        activeDialog = null;
        trigger?.focus();
        trigger = null;
    });
    form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (submitting || activeDialog !== dialog || !dialog.open || (recipient && !recipient.value)) {
            event.preventDefault();
            return;
        }
        setSubmitting(dialog, true);
    });
});

const failed = document.querySelector('[data-routing-reopen]');
if (failed) {
    openDialog(failed, buttonFor(failed));
} else if (['#forward', '#open-routing-forward'].includes(location.hash)) {
    const forward = document.getElementById('routing-forward');
    if (forward) openDialog(forward, buttonFor(forward));
}

window.addEventListener('pageshow', event => {
    if (!event.persisted || !activeDialog) return;
    const wasSubmitting = submitting;
    setSubmitting(activeDialog, false);
    if (wasSubmitting) activeDialog.close();
});
