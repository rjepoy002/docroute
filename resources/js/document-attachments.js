export function previewAttachment(url, mime, name) {
    const dialog = document.querySelector('[data-attachment-preview]');
    if (!dialog?.showModal) return false;

    const content = dialog.querySelector('[data-preview-content]');
    const media = document.createElement(mime === 'application/pdf' ? 'iframe' : 'img');
    if (media.tagName === 'IFRAME') {
        media.title = name;
        media.className = 'h-[68dvh] w-full rounded-lg border border-slate-200';
    } else {
        media.alt = name;
        media.className = 'mx-auto max-h-[68dvh] max-w-full rounded-lg object-contain';
    }
    media.src = url;
    content.replaceChildren(media);
    dialog.querySelector('[data-preview-title]').textContent = name;
    const openLink = dialog.querySelector('[data-preview-open]');
    openLink.href = url;
    dialog.showModal();
    dialog.addEventListener('close', () => {
        content.replaceChildren();
        openLink.removeAttribute('href');
    }, { once: true });
    return true;
}

document.querySelectorAll('[data-preview-attachment]').forEach(link => {
    link.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (previewAttachment(link.href, link.dataset.previewMime, link.dataset.previewName)) {
            event.preventDefault();
        }
    });
});

