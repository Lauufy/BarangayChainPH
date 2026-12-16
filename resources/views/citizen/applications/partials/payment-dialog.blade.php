<x-admin.modal id="payment-dialog" title="Payment details" size="max-w-3xl" trap-focus>
    <form id="payment-form" method="POST" enctype="multipart/form-data" class="space-y-5 p-4 sm:p-6">
        @csrf
        <div data-payment-loading tabindex="-1" data-modal-autofocus role="status" class="flex justify-center gap-2 text-sm [[hidden]]:hidden"><x-loading-indicator /> Loading payment…</div>
        <div data-panel></div>
        <fieldset data-proof hidden disabled class="min-w-0 space-y-4">
            <x-form.input light name="reference" label="Payment reference number" required maxlength="100" />
            <x-form.upload-docu compact name="screenshot" label="Proof of payment" text="Upload a screenshot · JPG, PNG or WebP" accept=".jpg,.jpeg,.png,.webp" :max-mb="5" required />
            <x-form.button type="submit" class="h-14 w-full" color="blue" loading-text="Submitting payment…">Submit payment</x-form.button>
        </fieldset>
        <p data-payment-error role="alert" class="text-sm text-red-700 dark:text-red-300"></p>
    </form>
</x-admin.modal>
