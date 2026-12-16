<section class="mt-5 grid items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-[1fr_auto] sm:gap-8 sm:p-6 dark:border-slate-700 dark:bg-slate-900">
    <x-payment-summary :application="$application" />
    @if ($application->payment_status !== 'free')
        <x-form.button class="h-14 w-full sm:w-auto" color="blue" data-modal-open="payment-dialog" aria-haspopup="dialog" data-payment-panel="{{ route('citizen.payments.panel',$application) }}">
            {{ match ($application->payment_status) {
                'paid' => 'View receipt', 'for_verification' => 'View payment', 'rejected' => 'Resubmit proof', default => 'Pay Now'
            } }}
        </x-form.button>
    @endif
</section>

