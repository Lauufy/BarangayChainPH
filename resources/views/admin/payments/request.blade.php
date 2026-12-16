<section class="my-5 space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5 dark:border-slate-700 dark:bg-slate-900">
    <x-payment-summary :application="$application" />
    @if (auth()->user()->hasPermission('permits.payments'))
        @if ($application->payment_status === 'unpaid' && !$application->discount_id)
            @php($discounts = \App\Models\Discount::choices($application->service_type,$application->original_fee))
            @if ($discounts)
                <form action="{{ route('admin.payments.apply',$application) }}" method="POST" class="grid min-w-0 gap-3 border-t border-slate-200 pt-4 dark:border-slate-700" data-payment-confirm="Apply this discount permanently?">
                    @csrf
                    <input type="hidden" name="amount" value="{{ $application->total_due }}">
                    <x-form.input light name="discount_id" type="select" label="Discount" placeholder="Choose a discount" :options="$discounts" required />
                    <p class="text-xs text-slate-600 dark:text-slate-300">Verify eligibility before applying a discount.</p>
                    <x-form.button :class="$permitActionClass" type="submit" color="blue" loading-text="Applying…">Apply discount</x-form.button>
                </form>
            @endif
        @endif
        @if ($application->submission_channel === 'walk_in' && in_array($application->payment_status,['unpaid','rejected']))
            <form method="POST" action="{{ route('admin.payments.cash',$application) }}" data-payment-confirm="Confirm receipt of ₱{{ number_format($application->total_due / 100,2) }} in cash?">
                @csrf
                <input type="hidden" name="amount" value="{{ $application->total_due }}">
                <x-form.button :class="$permitActionClass" type="submit" loading-text="Recording cash…">Mark paid in cash</x-form.button>
            </form>
        @endif
        @if ($application->payment_status !== 'free')
            @php($payment=$application->payments()->latest('id')->first())
            <x-form.button color="blue" :class="$permitActionClass" data-modal-open="{{ $payment && $payment->status !== 'rejected' ? 'review-'.$payment->id : 'await-payment' }}" aria-haspopup="dialog">
                {{ $application->payment_status === 'paid' ? 'View receipt' : 'Payment verification' }}
            </x-form.button>
            @if ($payment && $payment->status !== 'rejected')
                @include('admin.payments.review')
            @else
                <x-admin.modal id="await-payment" title="Payment verification" size="max-w-md">
                    <div class="space-y-4 p-5"><x-payment-summary :application="$application" /><p class="text-sm">No proof is awaiting review. The applicant can submit a screenshot from My Documents.</p></div>
                </x-admin.modal>
            @endif
        @endif
        @include('admin.payments.confirm')
    @endif
</section>
