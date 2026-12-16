<x-admin.modal id="payment-dialog" size="max-w-[922px]" trap-focus>
    <x-slot:title>
        Payment details
        <span data-payment-heading class="flex flex-wrap items-center gap-2 text-xs tracking-normal"></span>
    </x-slot:title>
    <form id="payment-form" method="POST" enctype="multipart/form-data" class="p-4 sm:p-[26px]">
        @csrf
        <div data-payment-loading tabindex="-1" data-modal-autofocus role="status" class="flex justify-center gap-2 text-sm [[hidden]]:hidden"><x-loading-indicator /> Loading payment…</div>
        <div class="grid gap-x-[26px] gap-y-4 md:grid-cols-2">
            <div data-panel class="col-span-full contents"></div>
            <fieldset data-proof hidden disabled class="min-w-0 space-y-3.5 md:col-start-2">
                <div class="pt-4">
                    <x-form.input raised name="reference" label="Payment reference number" placeholder="Enter transaction / reference number" required maxlength="100" />
                </div>
                <x-form.upload-docu compact name="screenshot" label="Proof of payment" text="Upload a screenshot · JPG, PNG or WebP" accept=".jpg,.jpeg,.png,.webp" :max-mb="5" required />
                <x-form.button type="submit" class="h-10 w-full" color="blue" loading-text="Submitting payment…">Submit payment</x-form.button>
            </fieldset>
        </div>
        <p data-payment-error role="alert" class="mt-3 text-sm text-red-300 empty:hidden"></p>
    </form>
</x-admin.modal>

<style @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
    #payment-dialog {
        --line: #203866;
        --card: #122346;
        background: rgb(3 9 25 / 85%);
        color-scheme: dark;
    }
    #payment-dialog > section, #payment-dialog [data-modal-body] {
        background: #0c1a39;
        border-color: var(--line);
        color: #f4f8ff;
    }
    #payment-dialog header {
        background: #09152e;
        border-color: var(--line);
        padding: 14px 20px 14px 26px;
        align-items: center;
    }
    #payment-dialog-title {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 4px 12px;
        margin: 0;
        font-size: 16px;
        color: white;
    }
    #payment-dialog [data-modal-close] { color: #95a6c2; }
    #payment-dialog [data-modal-close]:hover { background: var(--card); color: white; }
    #payment-form aside h2 { font-size: 16px; line-height: 22px; }
    #payment-form aside h2 + span { font-size: 10px; padding: 1px 8px; }
    #payment-form aside [data-unpaid] span { background: #373c30; color: #ffdc55; border: 1px solid #776923; }
    #payment-form aside dl { font-size: 12px; }
    #payment-form aside dd { font-family: monospace; }
    #payment-form aside dl div:last-child { border-color: var(--line); margin-top: 10px; padding-top: 12px; font-size: 14px; }
    #payment-form aside dl div:last-child dd { font-size: 16px; }
    #payment-form label[for=reference] {
        top: -19px; left: 0; transform: none; translate: none;
        color: #cedcf6; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase;
    }
    #payment-form input[name=reference], #payment-form [data-dropzone] {
        background: var(--card); border: 1px solid var(--line); border-radius: 11px; color: white;
    }
    #payment-form input[name=reference] { height: 41px; padding: 0 12px; font: 12px monospace; }
    #payment-form input::placeholder, #payment-form [data-placeholder] span:last-child { color: #9eb3d4; }
    #payment-form [data-upload] { gap: 4px; }
    #payment-form [data-upload] > span, #payment-form [data-placeholder], #payment-form [data-file] { color: white; font-size: 12px; }
    #payment-form [data-file] :is(p, button) { color: inherit; }
    #payment-form [data-dropzone] { height: 180px; border-style: dashed; background: #112144; }
    #payment-form [data-dropzone]:is(:hover,[data-dragging=true]), #payment-form input:focus { border-color: #62a8ff; }
    #payment-form [data-placeholder] svg { width: 32px; height: 32px; background: #1b376a; border-radius: 50%; }
    #payment-form [data-placeholder] circle { display: none; }
    #payment-form [data-placeholder] span { font-size: 12px; line-height: 14px; }
    #payment-form [data-placeholder] span:last-child { font-size: 10px; }
    #payment-form input[aria-invalid=true], #payment-form [data-dropzone]:has([aria-invalid=true]) { border-color: #ff838e; }
    #payment-form button[type=submit] { background: #18305e; color: #e0ecff; font-size: 12px; border-radius: 10px; }
    #payment-form button[type=submit]:hover { background: #234780; }
</style>
