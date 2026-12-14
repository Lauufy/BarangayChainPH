@extends('layouts.admin')
@section('title', 'Payment Counter')
@section('content')
    @php
        $user = auth()->user();
        $cash = $user->hasPermission('payments.confirm-cash');
        $waive = $user->hasPermission('payments.waive');
        $open = $application && in_array($application->status, ['pending', 'processing'], true) && ! $application->issuedDocuments()->exists();
        $card = 'space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900';
    @endphp
    <div class="admin-module mx-auto max-w-4xl space-y-5">
        <x-admin.page-header title="Payment Counter" text="Find an application by its exact reference number.">
            @if ($user->hasPermission('permits.review') && $user->hasPermission('permits.walk-in'))
                <a href="{{ route('admin.permits.walk-in') }}" class="font-semibold underline">New walk-in application</a>
            @endif
        </x-admin.page-header>
        <form action="{{ route('admin.payments.counter') }}" class="flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
                <x-form.input name="reference" label="Application reference" :value="$reference" :use-old="false" light required maxlength="100" />
            </div>
            <x-form.button type="submit" color="blue" loading-text="Finding…">Find request</x-form.button>
        </form>
        @if ($reference && ! $application)
            <p role="status">No application found. Check the reference number.</p>
        @elseif ($application)
            <section class="{{ $card }}">
                <div class="flex flex-wrap justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="text-lg font-bold">{{ $application->serviceTitle() }}</h2>
                        <p class="break-words">{{ $application->applicant_name }}</p>
                        <p class="break-all text-sm">{{ $application->reference_number }} · {{ ucfirst($application->status) }}</p>
                    </div>
                    <div>
                        <p class="text-sm">{{ $payment?->status->name ?? 'Unassigned fee' }}</p>
                        <strong class="text-2xl">{{ $payment || $fee ? '₱'.($payment?->amount ?? $fee->amount) : 'Not configured' }}</strong>
                    </div>
                </div>
                @if ($payment)
                    <p class="break-all text-sm">{{ $payment->reference_number }} · {{ $payment->method ?? 'No collection method' }} {{ $payment->xendit_payment_id ? '(TEST)' : '' }}</p>
                    @if ($payment->hasReceipt())
                        <a class="inline-block font-semibold underline" href="{{ route('payments.receipt', $payment) }}">Download Receipt</a>
                    @endif
                @elseif ($fee && $open && ($cash || $waive))
                    <form method="post" action="{{ route('admin.payments.counter.assign', $application) }}" data-confirm="Assign the current fee of ₱{{ $fee->amount }}?">
                        @csrf
                        <input type="hidden" name="quoted" value="{{ $fee->amount }}">
                        <x-form.button type="submit" color="blue" loading-text="Assigning…">Assign configured fee</x-form.button>
                    </form>
                @elseif ($open)
                    <p>Ask an administrator to configure and assign the service fee.</p>
                @else
                    <p>This application has no payment record. Existing documents are unchanged.</p>
                @endif
                @foreach (['payment', 'confirmed', 'reference_number', 'quoted', 'service_type'] as $field)
                    @error($field) <p role="alert" class="text-red-600 dark:text-red-300">{{ $message }}</p> @enderror
                @endforeach
            </section>
            @if ($payment && $open && in_array($payment->status->value, ['unpaid', 'pending', 'expired', 'failed'], true))
                @if ($payment->status->value === 'pending')
                    <p class="rounded-lg bg-amber-50 p-4 text-amber-900">An online checkout is pending. Confirmation will attempt to cancel it first. Wait for confirmation before accepting cash.</p>
                @endif
                <div class="grid gap-5 md:grid-cols-2">
                    @if ($cash)
                        <form method="post" action="{{ route('admin.payments.counter.cash', $application) }}" class="{{ $card }}"
                            data-confirm="Confirm cash collection?" data-fee="{{ $payment->amount }}">
                            @csrf
                            <input type="hidden" name="reference_number" value="{{ $payment->reference_number }}">
                            <h2 class="font-bold">Cash</h2>
                            <x-form.input name="amount_received" label="Amount received (PHP)" :use-old="is_string(old('amount_received'))" light required maxlength="13" inputmode="decimal" />
                            <p>Change <output class="font-bold" for="amount_received" aria-live="polite">—</output></p>
                            <x-form.button type="submit" color="blue" loading-text="Confirming cash…">Confirm cash payment</x-form.button>
                        </form>
                    @endif
                    @if ($waive)
                        <form method="post" action="{{ route('admin.payments.counter.waive', $application) }}" class="{{ $card }}" data-confirm="Waive the ₱{{ $payment->amount }} service fee?">
                            @csrf
                            <input type="hidden" name="reference_number" value="{{ $payment->reference_number }}">
                            <h2 class="font-bold">Fee waiver</h2>
                            <x-form.input name="waiver_reason" label="Reason for waiver" :use-old="is_string(old('waiver_reason'))" type="textarea" light required maxlength="500" />
                            <x-form.button type="submit" color="blue" loading-text="Waiving fee…">Waive fee</x-form.button>
                        </form>
                    @endif
                </div>
            @elseif ($payment?->hasReceipt() && $user->hasPermission('payments.refund') && ! $application->issuedDocuments()->exists())
                @if ($payment->refund_status === 'pending')
                    <form method="post" action="{{ route('admin.payments.counter.check-refund', $application) }}" class="{{ $card }}">
                        @csrf
                        <p>Refund awaiting Xendit confirmation. Document issuance is blocked.</p>
                        <x-form.button type="submit" color="blue" loading-text="Checking refund…">Check refund status</x-form.button>
                    </form>
                @else
                    <form method="post" action="{{ route('admin.payments.counter.refund', $application) }}" class="{{ $card }}"
                        data-confirm="{{ $payment->method === 'cash' ? 'Confirm you returned ₱'.$payment->amount.' in cash?' : 'Request a full Xendit test refund of ₱'.$payment->amount.'?' }}">
                        @csrf
                        <input type="hidden" name="reference_number" value="{{ $payment->reference_number }}">
                        <input type="hidden" name="previous" value="{{ $payment->refund_reference }}">
                        <h2 class="font-bold">Full refund</h2>
                        <x-form.input name="refund_reason" label="Reason for refund" :use-old="is_string(old('refund_reason'))" type="textarea" light required maxlength="500" />
                        <x-form.button type="submit" variant="danger" loading-text="Processing refund…">{{ $payment->method === 'cash' ? 'Record returned cash' : 'Refund test payment' }}</x-form.button>
                    </form>
                @endif
            @endif
            @if ($payment?->hasReceipt() && session('cash_receipt') === $payment->reference_number)
                @include('payments.result', ['paid' => true])
            @endif
        @endif
    </div>
@endsection

@push('page-scripts')
<script nonce="{{ app('csp-nonce') }}">
document.addEventListener('DOMContentLoaded', () => {
    const cents = value => {
        const match = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(value.trim());
        return match ? Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0')) : NaN;
    };
    document.querySelectorAll('form[data-confirm]').forEach(form => {
        const input = form.elements.amount_received;
        const update = () => {
            const change = cents(input.value) - cents(form.dataset.fee);
            const error = !Number.isFinite(change) ? 'Enter a valid amount.' : change < 0 ? 'Amount is below the fee.' : '';
            input.setCustomValidity(error);
            form.querySelector('output').textContent = !input.value ? '—' : error || '₱' + (change / 100).toFixed(2);
        };
        if (input) {
            input.addEventListener('input', update);
            update();
        }
        let busy = false;
        form.addEventListener('submit', async event => {
            if (form.elements.confirmed) return;
            event.preventDefault();
            if (busy) return;
            busy = true;
            try {
                const text = input ? 'Fee ₱' + form.dataset.fee + ' · Received ₱' + input.value + ' · Change ' + form.querySelector('output').textContent
                    : 'This action will be recorded in the audit log.';
                if (!await window.tConfirmation({title: form.dataset.confirm, text, confirmLabel: 'Confirm'})) return;
                const flag = Object.assign(document.createElement('input'), {type:'hidden', name:'confirmed', value:'1'});
                form.append(flag);
                form.requestSubmit();
            } finally {
                busy = false;
            }
        });
    });
});
</script>
@endpush
