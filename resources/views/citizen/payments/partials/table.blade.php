@inject('receipt', 'App\Services\PaymentReceipt')
<x-tables.card :paginator="$payments" :searchable="false" :per-page-options="[]">
    <x-tables.table :heads="['Reference', 'Document', 'Amount', 'Method', 'Submitted', 'Status', ['label' => 'Actions', 'align' => 'center']]"
        :empty="$payments->isEmpty()" message="No payment transactions to show.">
        @foreach ($payments as $payment)
            @php($application = $payment->application)
            <x-tables.row :reference="$application->reference_number">
                <td data-reference class="font-semibold text-slate-900 dark:text-slate-100">
                    {{ $application->reference_number }}
                    @if ($payment->receipt_number || $payment->reference)
                        <span class="block break-all text-xs font-normal">{{ $payment->receipt_number ?? $payment->reference }}</span>
                    @endif
                </td>
                <td data-title class="text-slate-600 dark:text-slate-300">{{ $application->serviceTitle() }}</td>
                <x-tables.detail label="Amount" always>₱{{ number_format($payment->amount / 100, 2) }}</x-tables.detail>
                <x-tables.detail label="Method">{{ $payment->methodLabel() }}</x-tables.detail>
                <x-tables.detail data-date label="Submitted">
                    {{ $payment->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—' }}
                </x-tables.detail>
                <x-tables.detail label="Status" always>
                    <x-tables.badge status :variant="match ($payment->status) {
                        'paid' => 'success', 'rejected' => 'danger', default => 'warning',
                    }">{{ Str::headline($payment->status) }}</x-tables.badge>
                </x-tables.detail>
                <x-tables.detail side="full" class="text-center">
                    @if ($receipt->available($payment))
                        <x-tables.action label="View Receipt" icon="file-search" variant="download"
                            data-modal-open="receipt-{{ $payment->id }}" aria-haspopup="dialog" />
                    @else
                        —
                    @endif
                </x-tables.detail>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</x-tables.card>

@foreach ($payments as $payment)
    @continue(! $receipt->available($payment))
    <x-admin.modal :id="'receipt-'.$payment->id" title="Payment receipt" size="max-w-md" compact-header trap-focus>
        @include('payments.summary', [
            'application' => $payment->application,
            'admin' => false,
            'embedded' => true,
            'showDownload' => false,
        ])
        <x-slot:footer>
            @include('payments.receipt-footer', ['admin' => false])
        </x-slot:footer>
    </x-admin.modal>
@endforeach
