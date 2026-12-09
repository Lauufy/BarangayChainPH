import { createFaceCamera } from '../identity/face-camera';

let activeForm;
let resetPhoto;

function initializeResidentPhoto() {
    const form = document.querySelector('[data-resident-photo]');
    if (form === activeForm) return;

    resetPhoto?.();
    activeForm = form;
    resetPhoto = null;
    if (!form) return;

    const modal = form.querySelector('[data-modal]');
    const idle = form.querySelector('[data-photo-idle]');
    const panel = form.querySelector('[data-face-camera]');
    const result = form.querySelector('[data-photo-result]');
    const preview = form.querySelector('[data-photo-preview]');
    const start = form.querySelector('[data-photo-start]');
    const retake = form.querySelector('[data-photo-retake]');
    const error = form.querySelector('[data-photo-error]');
    const consent = form.elements.photo_consent;
    const photo = form.elements.photo;
    let previewUrl;
    let modalOpen = false;

    if (form.elements.return_page.value !== 'details') {
        const url = new URL(window.location.href);
        if (url.searchParams.has('take_photo')) {
            url.searchParams.delete('take_photo');
            url.searchParams.delete('issue_on_verification');
            window.history.replaceState(window.history.state, '', url);
        }
    }

    function clearPhoto() {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        preview.replaceChildren();
        result.classList.add('hidden');
        photo.value = '';
    }

    const camera = createFaceCamera(panel, file => {
        const files = new DataTransfer();
        files.items.add(file);
        photo.files = files.files;

        previewUrl = URL.createObjectURL(file);
        const image = new Image();
        image.src = previewUrl;
        image.alt = 'Captured resident photo';
        image.className = 'h-full w-full -scale-x-100 object-cover';
        preview.replaceChildren(image);
        result.classList.remove('hidden');
        retake.focus();
    }, 'resident-photo.jpg');

    function openCamera() {
        if (!consent.checked) {
            error.textContent = 'Confirm that the resident consented to the photo.';
            consent.focus();
            return;
        }

        clearPhoto();
        idle.classList.add('hidden');
        error.textContent = '';
        camera.open();
    }

    resetPhoto = () => {
        camera.close();
        clearPhoto();
        error.textContent = '';
        idle.classList.remove('hidden');
    };

    function syncModal() {
        const open = !modal.classList.contains('hidden');
        if (open === modalOpen) return;
        modalOpen = open;
        if (!open) resetPhoto();
        else if (consent.checked) openCamera();
    }

    new MutationObserver(syncModal).observe(modal, { attributes: true, attributeFilter: ['class'] });
    syncModal();
    start.addEventListener('click', openCamera);
    retake.addEventListener('click', openCamera);
    consent.addEventListener('change', () => {
        if (consent.checked) openCamera();
        else resetPhoto();
    });

    form.addEventListener('submit', event => {
        if (photo.files.length) return;
        event.preventDefault();
        error.textContent = 'Take a resident photo before submitting.';
        const capture = panel.querySelector('[data-face-capture]');
        if (!idle.classList.contains('hidden')) start.focus();
        else if (!capture.disabled) capture.focus();
        else error.scrollIntoView({ block: 'nearest' });
    });
}

initializeResidentPhoto();
document.addEventListener('admin:content-swapped', initializeResidentPhoto);
window.addEventListener('pagehide', () => resetPhoto?.());
