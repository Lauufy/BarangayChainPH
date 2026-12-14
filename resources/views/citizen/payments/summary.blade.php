@use('App\Enums\PaymentStatus')
@php
    $status = $payment?->status;
    $pending = $status === PaymentStatus::Pending;
    $paid = $payment?->hasReceipt();
    $canPay = $payment && in_array($application->status, ['pending', 'processing'], true)
        && (in_array($status, [PaymentStatus::Unpaid, PaymentStatus::Failed, PaymentStatus::Expired], true)
            || ($pending && $payment->xendit_session_id));
    $returned = $payment && session('payment_reference') === $payment->reference_number;
@endphp
@if ($payment || in_array($application->status, ['pending', 'processing'], true))
    <section id="payment" aria-labelledby="fee-heading"
        class="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-(--blue-870)">
        <div class="min-w-0 space-y-1">
            <h2 id="fee-heading" class="font-semibold text-(--blue-900) dark:text-(--blue-300)">Service fee</h2>
            @if ($payment)
                <p class="text-lg font-bold">₱{{ $payment->amount }} <span class="ml-2 text-sm font-medium">{{ $status->name }}</span></p>
                <p class="break-all text-xs text-slate-600 dark:text-slate-300">{{ $payment->reference_number }}</p>
                @if ($payment->refund_status === 'pending')
                    <p class="text-sm">Your refund is being verified.</p>
                @elseif ($pending)
                    <p class="text-sm">Payment is being verified. Refresh status before trying again.</p>
                @elseif ($canPay)
                    <p class="text-sm">Xendit test checkout · No real payment will be collected.</p>
                @elseif ($paid)
                    <p class="text-sm">{{ $payment->method }} {{ $payment->xendit_payment_id ? '(TEST)' : '' }} · {{ $payment->paidDate() }} Manila</p>
                @endif
            @else
                <p class="text-sm">No fee has been assigned to this application.</p>
            @endif
            @error('payment') <p role="alert" class="text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-wrap items-center gap-3 text-sm">
            <a href="{{ route('citizen.payments.index') }}" class="font-semibold underline">Payment history</a>
            @if ($paid)
                <a href="{{ route('payments.receipt', $payment) }}" class="font-semibold underline">Download Receipt</a>
            @endif
            @if ($pending)
                @include('citizen.payments.refresh')
            @endif
            @if ($canPay)
                <form method="post" action="{{ route('citizen.payments.checkout', $payment) }}">
                    @csrf
                    <x-form.button type="submit" color="blue" loading-text="Opening checkout…">
                        {{ $pending ? 'Resume checkout' : 'Pay ₱'.$payment->amount }}
                    </x-form.button>
                </form>
            @endif
        </div>
    </section>
@endif

@if ($returned && ($paid || $pending))
    @include('payments.result')
@endif
