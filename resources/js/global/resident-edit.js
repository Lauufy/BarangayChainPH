document.addEventListener('click', event => {
    const action = event.target.closest('[data-resident-update-url]');
    if (!action) return;

    const form = document.querySelector('[data-resident-edit-form]');
    if (!form) return;

    form.action = action.dataset.residentUpdateUrl;
    form.elements.inline_resident_edit.value = '1';
    if (form.elements.return_to_walk_in) form.elements.return_to_walk_in.value = '';
    form.elements.display_resident_id.value = action.dataset.residentNumber;
    form.querySelector('[data-resident-edit-errors]').hidden = true;

    const values = JSON.parse(action.dataset.residentFields);
    for (const [name, value] of Object.entries(values)) {
        const field = form.elements.namedItem(name);
        if (field.hasAttribute('data-ph-mobile')) {
            field.dispatchEvent(new CustomEvent('phone:load', { bubbles: true, detail: { original: value } }));
        } else if (!field.hasAttribute('data-address')) field.value = value ?? '';
        field.removeAttribute('aria-invalid');
    }
    form.querySelector('[data-address-group]')?.dispatchEvent(new CustomEvent('address:load', { detail: values }));

    form.querySelectorAll('[data-error-for]').forEach(error => error.classList.add('hidden'));
}, true);
