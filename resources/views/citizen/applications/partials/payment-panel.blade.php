@if ($application->payment_status === 'paid')
    @include('payments.summary',['payment'=>$application->payments()->where('status','paid')->firstOrFail(),'admin'=>false])
@else
    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <strong>{{ $application->serviceTitle() }}</strong>
            <span>{{ $application->reference_number }}</span>
        </div>
        @if (in_array($application->payment_status,['unpaid','rejected']))
            @php($options = \App\Models\PaymentSetting::where('active',true)->orderBy('name')->get())
            <input type="hidden" name="amount" value="{{ $application->total_due }}" data-submit-url="{{ route('citizen.payments.store',$application) }}">
            <input type="hidden" name="revision">
            @if ($application->payment_status === 'rejected')
                <p class="text-sm">If you already paid, contact the office before paying again. References cannot be reused.</p>
            @endif
            <fieldset>
                <legend class="mb-3 font-semibold">Choose a payment method</legend>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @forelse ($options as $option)
                        <label class="relative flex min-h-20 cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border border-slate-300 p-3 text-center text-sm font-semibold has-checked:border-blue-600 has-checked:bg-blue-50 has-focus-visible:ring-2 dark:border-slate-600 dark:has-checked:bg-blue-950">
                            <input type="radio" class="absolute right-2 top-2 accent-blue-700" name="option_id" value="{{ $option->id }}" data-revision="{{ $option->revision }}" required>
                            <svg class="size-6 text-blue-700 dark:text-blue-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h4v4h3M14 18v3h3M21 14v2"/></svg>
                            <span class="max-w-full break-words">{{ $option->name }}</span>
                        </label>
                    @empty
                        <p class="col-span-full text-sm">Online payments are unavailable. Please contact the barangay office.</p>
                    @endforelse
                </div>
            </fieldset>
        @endif
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <div>
                @foreach ($options ?? [] as $option)
                    <div hidden data-account="{{ $option->id }}" class="space-y-2 text-center text-sm">
                        <img class="mx-auto size-44 rounded-lg bg-white object-contain p-2" alt="{{ $option->name }} payment QR" data-src="{{ route('citizen.payments.qr',['option'=>$option,'revision'=>$option->revision]) }}">
                        <p class="break-words font-semibold">{{ $option->account_name }}</p>
                        <button type="button" class="break-all text-blue-700 dark:text-blue-300" data-copy-account="{{ $option->account_number }}">{{ $option->account_number }} · <span>Copy</span></button>
                        <p class="whitespace-pre-line break-words text-left">{{ $option->instructions }}</p>
                    </div>
                @endforeach
                @if ($application->payment_status === 'for_verification')
                    <p class="text-sm">Your proof is awaiting staff verification. Please don’t pay again.</p>
                @endif
            </div>
            <aside class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800"><x-payment-summary :application="$application" /></aside>
        </div>
    </section>
@endif
