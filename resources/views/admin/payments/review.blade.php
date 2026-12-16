@php($isReceipt = $payment->status === 'paid')
<x-admin.modal :id="'review-'.$payment->id" :title="$isReceipt ? 'Payment receipt' : 'Payment verification'"
    :size="$isReceipt ? 'max-w-md' : 'max-w-3xl'" :compact-header="$isReceipt"
    :open="old('attempt') == $payment->id && $errors->any()" trap-focus>
    <div @class(['p-4 sm:p-6' => !$isReceipt])>
        @if ($isReceipt)
            @include('payments.summary', ['admin' => true, 'embedded' => true, 'showDownload' => false])
        @else
            <div class="grid items-start gap-5 md:grid-cols-2">
                <a target="_blank" rel="noopener" class="rounded-lg bg-slate-100 p-3 text-center text-sm dark:bg-slate-800" href="{{ route('admin.payments.proof',$payment) }}">
                    <img loading="lazy" alt="Payment screenshot" src="{{ route('admin.payments.proof',$payment) }}" class="mx-auto mb-2 max-h-64 object-contain md:max-h-96">
                    Open full screenshot
                </a>
                <div class="space-y-4 text-sm">
                    <p class="font-semibold">{{ $application->serviceTitle() }} · {{ $application->reference_number }}</p>
                    <p class="break-all">{{ $payment->methodLabel() }} · <strong>{{ $payment->reference }}</strong><br>{{ $payment->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>
                    <x-payment-summary :application="$application" />
                    <p>Match the reference and amount against the barangay account before approval.</p>
                    <form method="POST" action="{{ route('admin.payments.review',$payment) }}" data-payment-confirm="Approve this payment?">
                        @csrf
                        <input type="hidden" name="attempt" value="{{ $payment->id }}">
                        <input type="hidden" name="decision" value="approve">
                        <x-form.button type="submit" class="h-10 w-full py-2!" loading-text="Approving…">Approve payment</x-form.button>
                    </form>
                    <details @if(old('attempt') == $payment->id && $errors->has('reason')) open @endif>
                        <summary class="flex h-10 w-full cursor-pointer list-none items-center justify-center rounded-lg border border-red-200 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-950">Reject payment</summary>
                        <form class="mt-2 space-y-3" method="POST" action="{{ route('admin.payments.review',$payment) }}" data-payment-confirm="Reject this payment?">
                            @csrf
                            <input type="hidden" name="attempt" value="{{ $payment->id }}">
                            <input type="hidden" name="decision" value="reject">
                            <x-form.input light name="reason" :id="'reason-'.$payment->id" label="Reason for rejection" type="textarea" required maxlength="500" :use-old="old('attempt') == $payment->id" />
                            <x-form.button class="h-10 w-full py-2!" type="submit" color="red" loading-text="Rejecting…">Confirm rejection</x-form.button>
                        </form>
                    </details>
                </div>
            </div>
        @endif
    </div>
    @if ($isReceipt)
        <x-slot:footer>
            @include('payments.receipt-footer', ['admin' => true])
        </x-slot:footer>
    @endif
</x-admin.modal>
