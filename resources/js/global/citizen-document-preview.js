import { startLoading, stopLoading } from './data-loading';

const modal = document.getElementById('citizen-document-preview');

if (modal) {
    const body = modal.querySelector('[data-modal-body]');
    const loading = modal.querySelector('[data-document-loading]');
    const content = modal.querySelector('[data-document-content]');
    const status = modal.querySelector('[data-document-status]');
    const error = modal.querySelector('[data-document-error]');
    const form = modal.querySelector('[data-document-download]');
    const uuid = form.elements.namedItem('document_uuid');
    const button = form.querySelector('button');
    let previewRequest;
    let remaining = 0;
    let downloading = false;

    function showMessage(element, message = '') {
        element.textContent = message;
        element.hidden = !message;
    }

    function updateDownload(message = '') {
        button.disabled = downloading || remaining === 0;
        const allowance = remaining > 0
            ? `${remaining} PDF ${remaining === 1 ? 'download' : 'downloads'} remaining.`
            : 'Download limit reached.';
        showMessage(status, form.hidden ? '' : [message, allowance].filter(Boolean).join(' '));
    }

    function clearPreview() {
        previewRequest?.abort();
        content.replaceChildren();
        form.hidden = true;
        form.removeAttribute('action');
        uuid.value = '';
        showMessage(status);
        showMessage(error);
    }

    new MutationObserver(() => {
        if (modal.classList.contains('hidden')) clearPreview();
    }).observe(modal, { attributes: true, attributeFilter: ['class'] });

    document.addEventListener('click', async event => {
        const trigger = event.target.closest('[data-document-preview]');
        if (!trigger || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();

        clearPreview();
        const request = new AbortController();
        previewRequest = request;
        loading.hidden = false;
        body.scrollTop = 0;
        modal.classList.replace('hidden', 'flex');

        try {
            const response = await fetch(trigger.dataset.documentPreview, { signal: request.signal });
            if (!response.ok || response.redirected) throw new Error('Preview unavailable');
            const markup = await response.text();
            if (request.signal.aborted) return;
            content.innerHTML = markup;
            const preview = content.querySelector('[data-download-url]');
            if (preview) {
                form.action = preview.dataset.downloadUrl;
                uuid.value = preview.dataset.documentUuid;
                remaining = Number(preview.dataset.downloadsRemaining);
                form.hidden = false;
                updateDownload();
            }
        } catch {
            if (!request.signal.aborted) {
                showMessage(error, 'The preview could not be loaded. Close it and try again.');
            }
        } finally {
            if (!request.signal.aborted) loading.hidden = true;
        }
    });

    modal.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const controls = [...modal.querySelectorAll('a[href], button:not(:disabled)')]
            .filter(control => control.getClientRects().length > 0);
        const edge = event.shiftKey ? controls[0] : controls.at(-1);
        if (document.activeElement === edge || (event.shiftKey && document.activeElement === body)) {
            event.preventDefault();
            (event.shiftKey ? controls.at(-1) : controls[0]).focus();
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (downloading || button.disabled || form.hidden) return;

        const submittedUuid = uuid.value;
        let message = '';
        let failure = '';
        downloading = true;
        showMessage(error);
        startLoading(button);

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new FormData(form),
            });
            if (response.ok && response.headers.get('Content-Type') === 'application/pdf') {
                const filename = response.headers.get('Content-Disposition')?.match(/filename="([\w.-]+)"/)?.[1];
                const url = URL.createObjectURL(await response.blob());
                const link = document.createElement('a');
                link.href = url;
                link.download = filename || 'barangay-document.pdf';
                link.click();
                window.setTimeout(() => URL.revokeObjectURL(url), 30_000);
                if (submittedUuid === uuid.value) remaining = Number(response.headers.get('X-Downloads-Remaining'));
                message = 'Download started.';
            } else if (response.status === 403) {
                if (submittedUuid === uuid.value) remaining = 0;
            } else if (response.status === 412 || response.status === 423) {
                failure = 'The document’s clearance or version has changed. Close and reopen the preview.';
            } else if (response.redirected || [401, 419].includes(response.status)) {
                failure = 'Your session expired. Refresh the page and sign in again.';
            } else {
                failure = 'The PDF is unavailable. Please contact the barangay office for assistance.';
            }
        } catch {
            failure = 'The connection was interrupted. Reopen the preview to check your remaining downloads before trying again.';
        } finally {
            downloading = false;
            stopLoading(button);
            const sameDocument = submittedUuid === uuid.value;
            updateDownload(sameDocument ? message : '');
            if (sameDocument) showMessage(error, failure);
        }
    });
}
