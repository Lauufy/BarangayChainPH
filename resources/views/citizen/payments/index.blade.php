@extends('layouts.citizen')
@section('title', 'Payment History')
@section('content')
    <div class="space-y-5">
        <header class="border-b border-slate-200 pb-4 dark:border-slate-700">
            <h1 class="text-2xl font-bold text-(--blue-900) dark:text-(--blue-300)">Payment History</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Open an application to pay or check its status. Dates use Manila time.</p>
        </header>
        <x-tables.card :paginator="$payments" :searchable="false" :per-page-options="[]" item-label="payments">
            <x-tables.table :heads="['Payment reference', 'Service', 'Fee', 'Status', 'Method', 'Date paid', 'Receipt']"
                :empty="$payments->isEmpty()" message="No payments yet." hint="Service fees will appear here after you apply.">
                @foreach ($payments as $payment)
                    <x-tables.row :reference="$payment->reference_number">
                        <td data-reference class="break-all text-xs">{{ $payment->reference_number }}</td>
                        <td data-title>
                            <a class="font-semibold text-blue-800 underline dark:text-blue-300"
                                href="{{ route('citizen.applications.show', $payment->service_request_id) }}#payment">
                                {{ $payment->serviceRequest->serviceTitle() }}
                            </a>
                        </td>
                        <x-tables.detail label="Fee">₱{{ $payment->amount }}</x-tables.detail>
                        <td data-side="right">
                            <x-tables.badge :variant="match ($payment->status->value) {
                                'paid', 'waived' => 'success', 'failed', 'expired' => 'danger',
                                'unpaid', 'pending' => 'warning', default => 'neutral',
                            }">{{ $payment->status->name }}</x-tables.badge>
                            @if ($payment->refund_status === 'pending')
                                <span class="block text-xs">Refund pending</span>
                            @endif
                        </td>
                        <x-tables.detail label="Method">{{ $payment->method ?? '—' }} {{ $payment->xendit_payment_id ? '(TEST)' : '' }}</x-tables.detail>
                        <x-tables.detail label="Date paid">{{ $payment->paidDate() ?? '—' }}</x-tables.detail>
                        <x-tables.detail side="full">
                            @if ($payment->hasReceipt())
                                <a class="font-semibold underline" href="{{ route('payments.receipt', $payment) }}">Download Receipt</a>
                            @else
                                —
                            @endif
                        </x-tables.detail>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
        </x-tables.card>
    </div>
@endsection
