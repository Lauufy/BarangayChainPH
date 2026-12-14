@extends('layouts.admin')

@section('title', 'Service Fees')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Service Fees"
            text="Set each service fee in Philippine pesos. Enter 0 for a free service. Existing payment amounts stay the same." />
        @error('revision')
            <p role="alert" class="text-sm text-red-600">Reload this page to get the current fees.</p>
        @enderror
        <div class="divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white shadow-sm dark:divide-white/10 dark:border-white/10 dark:bg-slate-900">
            @foreach ($services as $slug => $service)
                @php($fee = $fees->get($service['type']))
                <form method="POST" action="{{ route('admin.payments.fees.update', $slug) }}"
                    data-service-fee="{{ $service['title'] }}" class="grid items-start gap-4 p-5 md:grid-cols-[1fr_14rem_auto]">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="revision" value="{{ $fee?->revision ?? 0 }}">
                    <div>
                        <h2 class="font-semibold text-slate-900 dark:text-white">{{ $service['title'] }}</h2>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            {{ ! $fee ? 'Not configured' : ($fee->amount === '0.00' ? 'Free' : 'Current fee: ₱'.$fee->amount) }}
                        </p>
                    </div>
                    <x-form.input :name="$slug" label="Fee (PHP)" :value="$fee?->amount" :use-old="is_string(old($slug))" light
                        inputmode="decimal" maxlength="13" required :aria-label="$service['title'].' fee in PHP'" />
                    <x-form.button type="submit" color="blue" loading-text="Saving fee…" class="w-full md:w-auto">
                        Save fee
                    </x-form.button>
                </form>
            @endforeach
        </div>
    </div>
@endsection

@push('page-scripts')
<script nonce="{{ app('csp-nonce') }}">
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('form[data-service-fee]').forEach(bindFeeConfirmation);
    });

    function bindFeeConfirmation(form) {
        let confirmed = false;
        let waiting = false;
        form.addEventListener('submit', async event => {
            if (confirmed) return;
            event.preventDefault();
            if (waiting) return;
            waiting = true;
            const amount = form.querySelector('[inputmode="decimal"]').value;
            try {
                confirmed = await window.tConfirmation({
                    title: 'Save this service fee?',
                    text: form.dataset.serviceFee + ' · ₱' + amount,
                    confirmLabel: 'Save fee',
                });
                if (confirmed) form.requestSubmit();
            } finally {
                confirmed = waiting = false;
            }
        });
    }
</script>
@endpush
