import './global/table-details';
import './global/form-validation';
import './global/phone-input';
import './global/data-loading';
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
