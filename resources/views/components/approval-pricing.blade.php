@props(['type', 'senior' => null])
@php
    $fee = (int) \App\Models\ServiceFee::where('service_type',$type)->value('amount');
    $seniorRate = $type === \App\Models\ServiceRequest::COMMUNITY_TAX_CERTIFICATE && $fee > \App\Models\Discount::SENIOR_PRICE;
    $automatic = $seniorRate && $senior;
    $discounts = !$automatic && $fee && auth()->user()->hasPermission('permits.payments')
        ? \App\Models\Discount::choices($type,$fee) : [];
@endphp
<input type="hidden" name="expected_fee" value="{{ $fee }}">
<div class="flex items-center justify-between rounded-lg bg-slate-50 px-4 py-3 text-sm dark:bg-slate-800">
    <span>Service fee</span>
    <strong class="tabular-nums">{{ $fee ? '₱'.number_format($fee/100,2) : 'Free' }}</strong>
</div>
@error('expected_fee') <p role="alert" class="text-sm text-red-600">{{ $message }}</p> @enderror
@if ($seniorRate && $senior !== false)
    <div data-senior-rate data-min-age="{{ \App\Models\Discount::SENIOR_AGE }}" @if (!$automatic) hidden @endif
        class="space-y-2 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
        <div class="flex justify-between gap-3"><span>Senior Citizen · Automatic</span><span>−₱{{ number_format(($fee - \App\Models\Discount::SENIOR_PRICE)/100,2) }}</span></div>
        <p class="text-right font-semibold">Pay ₱{{ number_format(\App\Models\Discount::SENIOR_PRICE/100,2) }}</p>
    </div>
@endif
@if ($discounts)
    <fieldset data-manual-discount class="min-w-0 space-y-2">
        <x-form.input light name="discount_id" type="select" label="Discount (optional)" placeholder="No discount" :options="$discounts" />
        <p class="text-xs text-slate-600 dark:text-slate-300">Verify eligibility before approval. Each option shows the final amount due.</p>
    </fieldset>
@else
    @error('discount_id') <p role="alert" class="text-sm text-red-600">{{ $message }}</p> @enderror
@endif
