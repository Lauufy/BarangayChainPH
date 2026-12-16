@if ($application->payment_status === 'paid')
    <div class="col-span-full text-slate-900 dark:text-white">
        @include('payments.summary',['payment'=>$application->payments()->where('status','paid')->firstOrFail(),'admin'=>false])
    </div>
@else
    <div data-payment-meta class="col-span-full flex flex-wrap items-center gap-2">
        <strong>{{ $application->serviceTitle() }}</strong>
        <span aria-hidden="true" class="text-slate-500">•</span>
        <span class="rounded-md border border-[#203866] bg-[#122346] px-2 py-0.5 font-mono text-[10px] leading-3 text-blue-200">{{ $application->reference_number }}</span>
    </div>
    <section class="min-w-0 space-y-4 text-xs md:row-span-2">
        @if (in_array($application->payment_status,['unpaid','rejected']))
            @php($options = \App\Models\PaymentSetting::where('active',true)->orderBy('name')->get())
            <input type="hidden" name="amount" value="{{ $application->total_due }}" data-submit-url="{{ route('citizen.payments.store',$application) }}">
            <input type="hidden" name="revision">
            @if ($application->payment_status === 'rejected')
                <p class="text-sm">If you already paid, contact the office before paying again. References cannot be reused.</p>
            @endif
            <fieldset>
                <legend class="mb-2 w-full font-semibold">
                    Choose a payment method
                    <span data-payment-channel class="float-right text-[10px] font-normal text-sky-300"></span>
                </legend>
                <div class="grid grid-cols-2 gap-3">
                    @forelse ($options as $option)
                        @php($bank = Str::contains(strtolower($option->name), 'maribank'))
                        <label class="relative flex min-h-20 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border border-[#203866] bg-[#122346] p-2 text-center font-bold hover:border-blue-400 has-checked:border-blue-400 has-checked:bg-[#18305e] has-checked:ring-2 has-checked:ring-blue-500/30 has-focus-visible:outline-2">
                            <input type="radio" class="absolute right-2.5 top-2.5 accent-blue-500" name="option_id" value="{{ $option->id }}" data-channel="{{ $bank ? 'InstaPay QR' : '' }}" data-revision="{{ $option->revision }}" required>
                            <svg aria-hidden="true" class="size-7 rounded-md border p-1.5 {{ $bank ? 'border-orange-400/40 bg-orange-400/15 text-orange-400' : 'border-sky-500/40 bg-blue-500/15 text-sky-400' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                @if ($bank)
                                    <rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4m2 0h3"/>
                                @else
                                    <path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h4v4h3M14 18v3h3M21 14v2"/>
                                @endif
                            </svg>
                            <span class="max-w-full break-words">{{ $option->name }}</span>
                        </label>
                    @empty
                        <p class="col-span-full text-sm">Online payments are unavailable. Please contact the barangay office.</p>
                    @endforelse
                </div>
            </fieldset>
            @foreach ($options as $option)
                <div hidden data-account="{{ $option->id }}" class="rounded-xl border border-[#203866] bg-[#122346] px-5 pt-[26px] pb-4 text-center">
                    <img class="mx-auto h-[189px] w-[153px] rounded-xl bg-white object-contain p-2" alt="{{ $option->name }} payment QR" data-src="{{ route('citizen.payments.qr',['option'=>$option,'revision'=>$option->revision]) }}">
                    <p class="mt-3.5 mb-1.5 text-sm font-bold break-words">{{ $option->account_name }}</p>
                    <button type="button" class="rounded-xl border border-[#203866] bg-[#0c1a39] px-3 py-1.5 font-mono text-xs break-all text-blue-300" data-copy-account="{{ $option->account_number }}">{{ $option->account_number }} · <span class="font-sans text-[10px] font-bold text-emerald-300">Copy</span></button>
                    <div class="mt-[18px] border-t border-[#203866] pt-3 text-left text-[10px]">
                        <p class="font-bold whitespace-pre-line uppercase">{{ $option->instructions ?: 'Pay first, take a screenshot and upload proof of payment' }}</p>
                        <p class="mt-1 text-blue-200">Ensure the reference number and total amount <strong class="text-white">(₱{{ number_format($application->total_due / 100, 2) }})</strong> are clearly visible.</p>
                    </div>
                </div>
            @endforeach
        @elseif ($application->payment_status === 'for_verification')
            <p class="text-sm">Your proof is awaiting staff verification. Please don’t pay again.</p>
        @endif
    </section>
    <aside class="self-start rounded-xl border border-[#203866] bg-[#122346] p-4">
        <div @if ($application->payment_status === 'unpaid') data-unpaid @endif>
            <x-payment-summary :application="$application" />
        </div>
    </aside>
@endif
