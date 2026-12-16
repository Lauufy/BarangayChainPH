<div class="grid grid-cols-2 gap-2">
    <x-form.button color="slate" class="h-10 px-2! py-2!" data-modal-close>Cancel</x-form.button>
    <a href="{{ route($admin ? 'admin.payments.receipt' : 'citizen.payments.receipt', $payment) }}" download
        class="inline-flex h-10 items-center justify-center rounded-lg bg-blue-900 px-2 py-2 text-sm font-semibold text-white hover:bg-blue-800 focus-visible:ring-2 focus-visible:ring-blue-400">
        Download PDF
    </a>
</div>
