import { startLoading, stopLoading } from './data-loading';

function confirmBetaDownload() {
    return window.tConfirmation({
        title: 'Download non-official document?',
        text: 'This copy is for testing only. You cannot use it for employment, business or government transactions. Downloading uses one copy from your allowance.',
        confirmLabel: 'Download',
    });
}

// Direct table actions are replaced during live updates.
document.addEventListener('submit', async event => {
    const button = event.target.querySelector('button[data-beta-download]');
    if (!button) return;
    event.preventDefault();
    if (button.disabled) return;
    button.disabled = true;
    try {
        if (!await confirmBetaDownload() || !button.isConnected) return;
        const form = event.target;
        const acknowledgment = document.createElement('input');
        acknowledgment.type = 'hidden';
        acknowledgment.name = 'beta_acknowledged';
        acknowledgment.value = '1';
        form.append(acknowledgment);
        form.submit();
        acknowledgment.remove();
    } finally {
        button.disabled = false;
        button.focus();
    }
});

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

        try {
            const data = new FormData(form);
            if (content.querySelector('[data-beta-download]')) {
                if (!await confirmBetaDownload() || submittedUuid !== uuid.value || form.hidden) {
                    button.focus();
                    return;
                }
                data.set('beta_acknowledged', '1');
            }
            startLoading(button);
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: data,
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
            } else if (response.status === 422) {
                failure = 'Reopen the preview and confirm the download notice.';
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

const reissueModal = document.getElementById('citizen-document-reissue');

if (reissueModal) {
    const form = document.getElementById('citizen-reissue-form');
    const submit = reissueModal.querySelector('[type="submit"]');
    const closeButtons = reissueModal.querySelectorAll('[data-modal-close]');
    const message = form.querySelector('[data-reissue-message]');
    const purpose = form.elements.namedItem('purpose');
    const other = form.querySelector('[data-reissue-other]');
    const file = form.elements.namedItem('requirements[reissue_support]');
    const errorFields = [...form.querySelectorAll('[data-reissue-error]')];

    function syncPurpose() {
        other.hidden = purpose.value !== 'Other';
        form.elements.namedItem('other_purpose').disabled = other.hidden;
    }

    function showErrors(errors = {}) {
        let firstInvalid;
        for (const error of errorFields) {
            const field = error.parentElement.querySelector('input, select, textarea');
            const text = errors[error.dataset.reissueError]?.[0] || '';
            error.textContent = text;
            error.hidden = !text;
            if (text) {
                field.setAttribute('aria-invalid', 'true');
                field.setAttribute('aria-describedby', error.id);
                firstInvalid ??= field;
            } else if (field.getAttribute('aria-describedby') === error.id) {
                field.removeAttribute('aria-invalid');
                field.removeAttribute('aria-describedby');
            }
        }
        return firstInvalid;
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-reissue-url]');
        if (!trigger) return;

        form.reset();
        file.dispatchEvent(new Event('change', { bubbles: true }));
        form.action = trigger.dataset.reissueUrl;
        for (const entry of form.querySelectorAll('[data-reissue-detail]')) {
            const key = entry.dataset.reissueDetail;
            entry.textContent = trigger.getAttribute(`data-reissue-${key}`) || '—';
        }
        form.elements.namedItem('contact_number').value = trigger.dataset.reissueContact || '';
        form.elements.namedItem('address').value = trigger.dataset.reissueAddress || '';
        const options = JSON.parse(trigger.dataset.reissuePurposes);
        purpose.replaceChildren(new Option('Select purpose', ''), ...options.map(option => new Option(option, option)));
        syncPurpose();
        showErrors();
        message.hidden = true;
        reissueModal.querySelector('[data-modal-body]').scrollTop = 0;
    });

    purpose.addEventListener('change', syncPurpose);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && submit.disabled && !reissueModal.classList.contains('hidden')) {
            event.stopImmediatePropagation();
        }
    }, true);

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;

        const body = new FormData(form);
        let validationErrors;
        let failure = 'Your reissue request could not be submitted. Please try again.';
        let redirecting = false;
        showErrors();
        message.hidden = true;
        startLoading(submit);
        closeButtons.forEach(button => { button.disabled = true; });

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body,
            });
            if (response.status === 201 && !response.redirected) {
                const result = await response.json();
                window.location.assign(result.url);
                redirecting = true;
            } else if ([409, 422].includes(response.status)) {
                const result = await response.json();
                validationErrors = result.errors;
                failure = validationErrors ? 'Check the highlighted fields and try again.' : result.message;
            } else if (response.status === 429) {
                failure = 'Too many submission attempts. Wait a minute and try again.';
            } else if (response.redirected || [401, 419].includes(response.status)) {
                failure = 'Your session expired. Refresh the page and sign in again.';
            }
        } catch {
            failure = 'The submission could not be confirmed. Check My Applications before trying again.';
        } finally {
            if (!redirecting) {
                stopLoading(submit);
                closeButtons.forEach(button => { button.disabled = false; });
                message.textContent = failure;
                message.hidden = false;
                showErrors(validationErrors)?.focus();
            }
        }
    });
}
