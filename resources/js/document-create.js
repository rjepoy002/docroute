import { initRecipientPicker } from './recipient-picker';

import { previewAttachment } from './document-attachments';
import { initDocumentCamera } from './document-camera';

const form = document.querySelector('[data-paperless-create]');
if (form) initDocumentCreate(form);

function initDocumentCreate(form) {
    const dialog = document.querySelector('[data-send-dialog]');
    const confirmButton = dialog.querySelector('[data-confirm-send]');
    const cancelButton = dialog.querySelector('[data-cancel-send]');
    const submitButton = form.querySelector('button:not([type])');
    const errors = form.querySelector('[data-send-errors]');
    const upload = form.querySelector('[data-files]');
    const message = form.querySelector('[data-attachment-message]');
    const list = form.querySelector('[data-attachment-list]');
    const itemTemplate = form.querySelector('[data-attachment-row]');
    const count = form.querySelector('[data-attachment-count]');
    const types = form.dataset.mimeTypes.split(',');
    const limit = Number(form.dataset.maxFiles);
    const maxFile = Number(form.dataset.maxFileBytes);
    const maxTotal = Number(form.dataset.maxTotalBytes);
    const attachments = [];
    let sending = false;

    const recipient = initRecipientPicker(form);
    initDocumentCamera(file => addFiles([file], 'camera'));
    form.querySelector('[data-pick-files]').addEventListener('click', () => upload.click());
    upload.addEventListener('change', () => {
        addFiles(Array.from(upload.files), 'upload');
        upload.value = '';
    });

    function addFiles(files, source) {
        const issues = [];
        let attached = false;
        for (const file of files) {
            const mime = types.includes(file.type) ? file.type : mimeFromExtension(file.name);
            if (!types.includes(mime)) {
                issues.push(file.name + ' must be a PDF, JPEG, PNG, or WebP file.');
                continue;
            }
            if (!file.size || file.size > maxFile) {
                issues.push(file.name + ' must be non-empty and at most ' + formatBytes(maxFile) + '.');
                continue;
            }
            if (attachments.length >= limit) {
                issues.push(file.name + ' was not added because the limit is ' + limit + ' files.');
                continue;
            }
            if (attachments.reduce((total, item) => total + item.file.size, file.size) > maxTotal) {
                issues.push(file.name + ' was not added because the combined limit is ' + formatBytes(maxTotal) + '.');
                continue;
            }
            attachments.push({ file, source, mime, url: URL.createObjectURL(file) });
            attached = true;
        }
        message.textContent = issues.join(' ');
        message.hidden = !issues.length;
        renderAttachments();
        return attached;
    }

    function renderAttachments() {
        list.replaceChildren();
        attachments.forEach((item, index) => {
            const row = itemTemplate.content.cloneNode(true);
            row.querySelector('[data-file-name]').textContent = item.file.name;
            row.querySelector('[data-file-size]').textContent = formatBytes(item.file.size);
            if (item.mime.startsWith('image/')) {
                const thumbnail = row.querySelector('[data-file-thumbnail]');
                thumbnail.src = item.url;
                thumbnail.hidden = false;
                row.querySelector('[data-file-icon]').hidden = true;
            }
            const preview = row.querySelector('[data-file-preview]');
            preview.setAttribute('aria-label', 'Preview ' + item.file.name);
            preview.addEventListener('click', () => previewAttachment(item.url, item.mime, item.file.name));
            const remove = row.querySelector('[data-file-remove]');
            remove.setAttribute('aria-label', 'Remove ' + item.file.name);
            remove.addEventListener('click', () => {
                URL.revokeObjectURL(item.url);
                attachments.splice(index, 1);
                message.hidden = true;
                renderAttachments();
                (list.querySelectorAll('[data-file-remove]')[index] ??
                    list.lastElementChild?.querySelector('[data-file-remove]') ??
                    form.querySelector('[data-pick-files]')).focus();
            });
            list.append(row);
        });
        count.hidden = attachments.length === 0;
        count.textContent = attachments.length === 1 ? '1 attachment' : attachments.length + ' attachments';
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (sending || dialog.open) return;

        if (!form.elements.recipient_id.value) {
            recipient.reportValidity();
            return;
        }

        for (const field of ['title', 'department_id', 'priority']) {
            const input = form.elements[field];
            dialog.querySelector('[data-summary="' + field + '"]').textContent =
                input.selectedOptions ? input.selectedOptions[0].textContent : input.value;
        }
        dialog.querySelector('[data-summary="recipient_id"]').textContent = recipient.value;
        dialog.querySelector('[data-summary-count-label]').hidden = attachments.length === 0;
        const summaryCount = dialog.querySelector('[data-summary-count]');
        summaryCount.hidden = attachments.length === 0;
        summaryCount.textContent = attachments.length;
        dialog.showModal();
    });
    cancelButton.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (sending) event.preventDefault();
    });
    confirmButton.addEventListener('click', async () => {
        if (sending) return;

        sending = true;
        dialog.setAttribute('aria-busy', 'true');
        confirmButton.disabled = cancelButton.disabled = submitButton.disabled = true;
        confirmButton.textContent = 'Sending…';
        errors.hidden = true;
        const data = new FormData(form);
        data.append('attachment_count', attachments.length);
        for (const { file, source } of attachments) {
            data.append('attachments[]', file, file.name);
            data.append('attachment_sources[]', source);
        }

        let redirecting = false;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: data,
                headers: { Accept: 'application/json' },
            });
            const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : {};
            if (response.ok && result.redirect) {
                const destination = new URL(result.redirect, location.href);
                if (destination.origin !== location.origin) throw new Error('Unexpected redirect origin.');
                redirecting = true;
                window.location.replace(destination);
                return;
            }
            let notices = response.status === 422 ? Object.values(result.errors ?? {}).flat() : [];
            if (response.status === 413) notices = ['The upload exceeds the server request limit. Remove some attachments and try again.'];
            if (response.status === 419 || response.redirected) notices = ['Your session may have expired. Sign in again and reopen Create Document. Keep this tab open to refer to your entries.'];
            showErrors(notices.length ? notices : ['The document could not be sent. Your form and attachments are still here. Please try again.']);
        } catch {
            showErrors(['The send result could not be confirmed. Retry this form to check without sending a duplicate.']);
        } finally {
            if (!redirecting) {
                sending = false;
                dialog.removeAttribute('aria-busy');
                confirmButton.disabled = cancelButton.disabled = submitButton.disabled = false;
                confirmButton.textContent = 'Confirm & Send';
            }
        }
    });

    function showErrors(notices) {
        dialog.close();
        errors.replaceChildren(...notices.map(notice => {
            const line = document.createElement('p');
            line.textContent = notice;
            return line;
        }));
        errors.hidden = false;
        errors.focus();
    }
}

function mimeFromExtension(filename) {
    return { pdf: 'application/pdf', png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', webp: 'image/webp' }
        [filename.split('.').pop().toLowerCase()];
}

function formatBytes(bytes) {
    return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(0.1, bytes / 1024).toFixed(1) + ' KB';
}

