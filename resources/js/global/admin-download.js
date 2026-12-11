import { startLoading, stopLoading } from './data-loading';

const initializedForms = new WeakSet();

function initializeDownload(exportForm) {
    if (initializedForms.has(exportForm)) return;
    initializedForms.add(exportForm);

    const modal = exportForm.closest('[data-modal]');
    const submitButton = modal.querySelector('button[type="submit"]');
    const scope = exportForm.elements.namedItem('scope');
    const date = exportForm.elements.namedItem('date');
    const dateField = exportForm.querySelector('[data-export-date]');
    const datasets = exportForm.querySelector('[data-report-export-datasets]');
    const allMessage = exportForm.querySelector('[data-report-export-all]');
    const failure = exportForm.querySelector('[data-export-failure]');
    const status = exportForm.querySelector('[data-export-status]');
    const fieldErrors = [...exportForm.querySelectorAll('[data-export-error]')];

    function showFieldErrors(errors = {}) {
        let firstInvalid = null;
        fieldErrors.forEach(error => {
            const name = error.dataset.exportError;
            const fieldName = error.dataset.exportField || name;
            const field = [...exportForm.elements].find(element => element.name === fieldName);
            const invalidKey = Object.keys(errors).find(key => key === name || key.startsWith(name + '.'));
            const message = errors[invalidKey]?.[0] || '';
            error.textContent = message;
            error.hidden = !message;
            if (message) {
                field?.setAttribute('aria-invalid', 'true');
                firstInvalid ??= field;
            } else {
                field?.removeAttribute('aria-invalid');
            }
        });
        return firstInvalid;
    }

    function showFailure(message = '') {
        failure.textContent = message;
        failure.hidden = !message;
    }

    function updateScope() {
        if (dateField) {
            const useDate = scope.value === 'date';
            dateField.hidden = !useDate;
            date.disabled = !useDate;
            date.required = useDate;
        }
        if (datasets) {
            const useSelection = scope.value === 'custom';
            datasets.hidden = !useSelection;
            datasets.disabled = !useSelection;
            allMessage.hidden = useSelection;
        }
    }

    updateScope();
    exportForm.addEventListener('change', () => {
        updateScope();
        showFieldErrors();
        showFailure();
        status.textContent = '';
    });

    exportForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (submitButton.disabled) return;

        const url = new URL(exportForm.action);
        url.search = new URLSearchParams(new FormData(exportForm));
        showFieldErrors();
        showFailure();
        status.textContent = '';
        startLoading(submitButton);
        let focusTarget = submitButton;

        try {
            const confirmed = await window.tConfirmation({
                title: exportForm.dataset.confirmTitle || 'Export directory records?',
                text: exportForm.dataset.confirmText || 'This file contains personal information. Share it only with authorized people.',
                confirmLabel: 'Download',
            });
            if (!confirmed) return;

            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (response.status === 422) {
                const { errors } = await response.json();
                const invalidField = showFieldErrors(errors);
                if (invalidField) {
                    focusTarget = invalidField;
                } else {
                    showFailure(Object.values(errors || {}).flat()[0] || 'Check your export settings and try again.');
                }
                return;
            }
            if (response.status === 409) {
                showFailure('An export is already being prepared. Wait a moment and try again.');
                return;
            }
            if (response.redirected || response.status === 401 || response.status === 403) {
                showFailure('Your session no longer has export access. Sign in as an administrator and try again.');
                return;
            }
            if (response.status === 429) {
                showFailure('Too many export requests. Wait a minute and try again.');
                return;
            }

            const disposition = response.headers.get('Content-Disposition') || '';
            const filename = disposition.match(/filename="?([a-z0-9.-]+)"?(?:;|$)/i)?.[1];
            if (!response.ok || !filename) {
                showFailure('The export could not be prepared. Please try again.');
                return;
            }

            const downloadUrl = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = downloadUrl;
            link.download = filename;
            link.hidden = true;
            document.body.append(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 30_000);
            status.textContent = 'Download started.';
        } catch {
            showFailure('The export could not be prepared. Please try again.');
        } finally {
            stopLoading(submitButton);
            if (modal.isConnected && !modal.classList.contains('hidden')) focusTarget.focus();
        }
    });
}

function initializeDownloads() {
    document.querySelectorAll('[data-admin-download]').forEach(initializeDownload);
}

initializeDownloads();
document.addEventListener('admin:content-swapped', initializeDownloads);
