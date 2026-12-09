    <x-admin.modal id="residentSignInReceiptModal" title="Resident Sign-In Details"
        :subtitle="$resident->full_name" :open="true" :close-on-backdrop="false" size="max-w-md">
        <div class="space-y-4 p-5 sm:p-6">
            <p class="text-sm">Give these details directly to the resident. The temporary password appears only in this dialog.</p>
            <dl class="space-y-4 rounded-lg bg-slate-50 p-4 dark:bg-white/5">
                <div>
                    <dt class="text-sm text-slate-600 dark:text-slate-300">Resident ID</dt>
                    <dd class="mt-1 break-all font-mono font-medium">{{ $resident->resident_number }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-slate-600 dark:text-slate-300">Temporary password</dt>
                    <dd id="temporary-resident-password" class="mt-1 break-all font-mono font-medium">{{ $temporaryPassword }}</dd>
                </div>
            </dl>
        </div>

        <x-slot:footer>
            <div class="flex justify-end">
                <x-form.button color="blue" data-modal-close>Done</x-form.button>
            </div>
        </x-slot:footer>
    </x-admin.modal>

    <script @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
        (() => {
            window.history.replaceState(window.history.state, '', @json($directoryUrl));
            const receipt = document.getElementById('residentSignInReceiptModal');
            const clearPassword = () => {
                document.getElementById('temporary-resident-password').textContent = '';
            };
            new MutationObserver(() => {
                if (receipt.classList.contains('hidden')) clearPassword();
            }).observe(receipt, {attributes: true, attributeFilter: ['class']});
            window.addEventListener('pagehide', clearPassword, { once: true });
        })();
    </script>
