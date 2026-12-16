import { startLoading, stopLoading } from './data-loading';

let active;
function bindPaymentDialog() {
    active?.abort();
    const form = document.getElementById('payment-form');
    if (!form) return;
    active = new AbortController();
    const panel = form.querySelector('[data-panel]');
    const heading = form.closest('#payment-dialog').querySelector('[data-payment-heading]');
    const proof = form.querySelector('[data-proof]');
    const message = form.querySelector('[data-payment-error]');
    const loader = form.querySelector('[data-payment-loading]');
    const submit = form.querySelector('[type=submit]');
    let version = 0;
    let sending = false;

    document.addEventListener('click', async event => {
        const trigger = event.target.closest('[data-payment-panel]');
        if (!trigger || sending) return;
        const current = ++version;
        form.reset();
        form.elements.screenshot.dispatchEvent(new Event('change', { bubbles: true }));
        panel.replaceChildren();
        panel.removeAttribute('role');
        heading.replaceChildren();
        form.elements.reference.removeAttribute('aria-invalid');
        form.elements.screenshot.removeAttribute('aria-invalid');
        proof.hidden = proof.disabled = true;
        loader.hidden = false;
        message.textContent = '';
        try {
            const result = await fetch(trigger.dataset.paymentPanel, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }, redirect: 'error', cache: 'no-store'
            });
            if (!result.ok) throw new Error();
            const html = await result.text();
            if (version !== current) return;
            panel.innerHTML = html;
            const meta = panel.querySelector('[data-payment-meta]');
            if (meta) {
                heading.append(...meta.childNodes);
                meta.remove();
            }
        } catch {
            if (version === current) message.textContent = 'Could not load payment details. Close and try again.';
        } finally {
            if (version === current) loader.hidden = true;
        }
    }, { signal: active.signal });

    form.addEventListener('change', event => {
        if (event.target.name !== 'option_id') return;
        const selected = event.target;
        panel.querySelector('[data-payment-channel]').textContent = selected.dataset.channel;
        form.elements.revision.value = selected.dataset.revision;
        message.textContent = '';
        for (const account of panel.querySelectorAll('[data-account]')) {
            account.hidden = account.dataset.account !== selected.value;
            if (!account.hidden) {
                const image = account.querySelector('img');
                image.onerror = () => {
                    if (!account.hidden) message.textContent = 'QR unavailable. Confirm account details with the office before paying.';
                };
                image.src = image.dataset.src;
            }
        }
        proof.hidden = proof.disabled = false;
    });

    form.addEventListener('click', async event => {
        const copy = event.target.closest('[data-copy-account]');
        if (!copy) return;
        try {
            await navigator.clipboard.writeText(copy.dataset.copyAccount);
            copy.querySelector('span').textContent = 'Copied';
        } catch {
            copy.querySelector('span').textContent = 'Select the number to copy';
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (sending || proof.disabled) return;
        sending = true;
        message.textContent = '';
        startLoading(submit);
        const body = new FormData(form);
        proof.disabled = true;
        panel.inert = true;
        try {
            const response = await fetch(panel.querySelector('[data-submit-url]').dataset.submitUrl, {
                method: 'POST', body, headers: { Accept: 'application/json' }, redirect: 'error'
            });
            const result = await response.json();
            if (response.status === 422 && result.errors) {
                message.textContent = Object.values(result.errors).flat().join(' ');
                for (const name of ['reference','screenshot']) {
                    form.elements[name].setAttribute('aria-invalid', String(Boolean(result.errors[name])));
                }
            } else if (response.ok && result.submitted) {
                form.reset();
                form.elements.screenshot.dispatchEvent(new Event('change', { bubbles: true }));
                panel.textContent = 'Payment submitted for verification. You can close this window and check the status in My Documents.';
                panel.setAttribute('role','status');
                proof.hidden = true;
            } else throw new Error();
        } catch {
            message.textContent = 'Submission could not be confirmed. Check your payment status before retrying.';
        }
        panel.inert = false;
        proof.disabled = proof.hidden;
        stopLoading(submit);
        sending = false;
    });
}

bindPaymentDialog();
document.addEventListener('citizen:content-swapped', bindPaymentDialog);
