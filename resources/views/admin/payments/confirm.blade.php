@push('page-scripts')
<script nonce="{{ app('csp-nonce') }}">
document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('form[data-payment-confirm]') || form.dataset.confirmed) return;
    event.preventDefault();
    if (form.dataset.confirming) return;
    form.dataset.confirming = '1';
    const ok = await window.tConfirmation({
        title: form.dataset.paymentConfirm,
        text: form.dataset.confirmDetails || 'Check the request and amount before confirming.',
        confirmLabel: 'Confirm'
    });
    delete form.dataset.confirming;
    if (ok) {
        form.dataset.confirmed = '1';
        form.requestSubmit(event.submitter || undefined);
        delete form.dataset.confirmed;
    }
}, true);
</script>
@endpush
