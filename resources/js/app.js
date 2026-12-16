import './global/table-details';
import './global/form-validation';
import './global/phone-input';
import './global/data-loading';
import './global/payments';
import './global/admin-download';
import './global/citizen-document-preview';
import './global/resident-photo';
import './global/resident-edit';
import './global/lazy-loading';
import './global/password-strength';
import './global/password-toggle';
import './global/theme';
import './reveal';
import './help-search';
import './ticket-composer';
import './address-select.js';

if (document.getElementById('id-scanner')) {
    window.idImageValidatorReady = () => import('./identity/id-image-validator.js');
    document.dispatchEvent(new Event('id-image-validator-ready'));
}

// Native dialogs handle Escape, focus containment and returning focus to the opener.
const warningDialog = document.getElementById('error-warning');
if (warningDialog) {
    if (warningDialog.hasAttribute('data-warning')) warningDialog.showModal();

    function showWarning(data, code) {
        if (typeof data?.title !== 'string' || typeof data.message !== 'string') return;
        warningDialog.querySelector('h2').textContent = data.title;
        warningDialog.querySelector('p').textContent = data.message;
        warningDialog.querySelector('[data-error-code]').textContent = code;
        if (!warningDialog.open) warningDialog.showModal();
    }

    const originalFetch = window.fetch;
    window.fetch = async (...args) => {
        const response = await originalFetch(...args);
        if (response.headers.get('X-Error-Modal') === '1') {
            response.clone().json().then(data => showWarning(data, response.headers.get('X-Error-Code'))).catch(() => {});
        }
        return response;
    };

    const send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function (...args) {
        this.addEventListener('loadend', () => {
            if (this.getResponseHeader('X-Error-Modal') !== '1') return;
            if (this.responseType === 'json') showWarning(this.response, this.getResponseHeader('X-Error-Code'));
            else if (!this.responseType || this.responseType === 'text') {
                try { showWarning(JSON.parse(this.responseText), this.getResponseHeader('X-Error-Code')); } catch { /* Invalid JSON */ }
            }
        }, { once: true });
        return send.apply(this, args);
    };
}
