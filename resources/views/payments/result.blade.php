<x-admin.modal id="payment-result" :open="true" :trap-focus="true" size="max-w-md"
    :title="$paid ? 'Payment Successful' : 'Payment is being verified'">
    <div class="space-y-4 p-5 text-sm">
        @if ($paid)
            @if ($payment->xendit_payment_id)
                <p class="rounded-md bg-amber-50 p-3 font-medium text-amber-900">TEST · No real funds were collected.</p>
            @endif
            <dl class="space-y-3">
                @foreach (['Reference number' => $payment->reference_number, 'Service' => $application->serviceTitle(),
                    'Amount' => '₱'.$payment->amount, 'Method' => $payment->method, 'Date (Manila)' => $payment->paidDate()] as $label => $value)
                    <div class="flex flex-wrap justify-between gap-2">
                        <dt>{{ $label }}</dt><dd class="break-all font-semibold">{{ $value }}</dd>
                    </div>
                @endforeach
                @if ($payment->method === 'cash')
                    <div class="flex justify-between"><dt>Cash received</dt><dd>₱{{ $payment->amount_received }}</dd></div>
                    <div class="flex justify-between font-bold"><dt>Change</dt><dd>₱{{ $payment->change }}</dd></div>
                @endif
            </dl>
        @else
            <p>We haven’t confirmed this payment yet. Check its status before paying again.</p>
        @endif
    </div>
    <x-slot:footer>
        <div class="flex flex-wrap items-center justify-end gap-3">
            <x-form.button variant="secondary" data-modal-close>Close</x-form.button>
            @if ($paid)
                <a class="rounded-lg bg-blue-900 px-4 py-3 text-sm font-semibold text-white" href="{{ route('payments.receipt', $payment) }}">Download Receipt</a>
            @else
                @include('citizen.payments.refresh')
            @endif
        </div>
    </x-slot:footer>
</x-admin.modal>
