<div @class([
    'space-y-4 p-5 text-sm',
    'mx-auto max-w-md rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900' => !($embedded ?? false),
])>
    <div class="space-y-2 border-b border-dashed border-slate-300 pb-4 text-center">
        <svg class="mx-auto size-10 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="10"/><path d="m7 12 3 3 7-7"/></svg>
        <h3 class="text-lg font-bold">Payment successful</h3>
        <p>{{ $payment->receipt_number }}</p>
    </div>
    <dl class="space-y-2">
        @foreach (['Request'=>$application->reference_number,'Confirmed (Manila)'=>$payment->confirmedAt(),'Method'=>$payment->methodLabel(),'Reference'=>$payment->reference,'Service'=>$application->serviceTitle()] as $label=>$value)
            @if (filled($value))
                <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="min-w-0 break-words text-right font-medium">{{ $value }}</dd></div>
            @endif
        @endforeach
    </dl>
    <x-payment-summary :application="$application" />
    @if ($showDownload ?? true)
        <a class="flex h-14 w-full items-center justify-center rounded-lg bg-blue-900 px-4 py-3.5 font-semibold text-white hover:bg-blue-800" href="{{ route($admin ? 'admin.payments.receipt' : 'citizen.payments.receipt',$payment) }}">Download PDF receipt</a>
    @endif
</div>
