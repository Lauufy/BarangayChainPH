@props(['application'])
<div class="space-y-3">
    <div class="flex items-center justify-between gap-3">
        <h2 class="text-lg font-semibold">Payment</h2>
        <x-tables.badge :variant="$application->paymentCleared() ? 'success' : ($application->payment_status === 'rejected' ? 'danger' : 'warning')">
            {{ Str::headline($application->payment_status) }}
        </x-tables.badge>
    </div>
    <dl class="space-y-1 text-sm tabular-nums">
        <div class="flex justify-between"><dt>Original fee</dt><dd>₱{{ number_format($application->original_fee / 100, 2) }}</dd></div>
        <div class="flex justify-between gap-3"><dt>Discount {{ $application->discount_name ?? $application->discount?->name }}</dt><dd>{{ $application->discount_amount ? '−' : '' }}₱{{ number_format($application->discount_amount / 100, 2) }}</dd></div>
        <div class="flex justify-between border-t border-slate-300 pt-2 font-semibold"><dt>Total</dt><dd>₱{{ number_format($application->total_due / 100, 2) }}</dd></div>
    </dl>
    @if ($application->payment_status === 'rejected')
        <p role="alert" class="break-words text-sm text-red-700 dark:text-red-300">Reason for rejection — {{ $application->payments()->latest('id')->value('reason') }}</p>
    @endif
    @error('payment') <p role="alert" class="text-sm text-red-600">{{ $message }}</p> @enderror
</div>
