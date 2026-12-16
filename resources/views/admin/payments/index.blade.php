@extends('layouts.admin')
@section('title', 'Payments & Fees')
@section('content')
<div id="payment-results" data-live-query class="admin-module space-y-5 group/query">
    @include('admin.payments.nav')
    @php($receipts = $tab === 'receipts')
    <x-tables.card :paginator="$payments" :searchable="false" :per-page-options="[]" :item-label="$receipts ? 'receipts' : 'payments'">
        @include('admin.payments.toolbar', ['total' => $payments->total()])
        <x-tables.table :heads="['Request', 'Service', 'Method', 'Amount', 'Status', 'Date & Time', 'Details']"
            :empty="$payments->isEmpty()" :message="$receipts ? 'No matching receipts.' : 'No matching payments awaiting verification.'">
            @foreach ($payments as $payment)
                @php($application = $payment->application)
                <x-tables.row :details="false">
                    <td data-title data-label="Request">
                        <a class="wrap-anywhere font-medium text-slate-900 hover:underline dark:text-slate-100" href="{{ route('admin.permits.show', $application) }}">{{ $application->reference_number }}</a>
                        <p class="wrap-anywhere text-xs text-slate-500 dark:text-slate-400">{{ $application->applicant_name }}</p>
                    </td>
                    <td data-label="Service">{{ $application->serviceTitle() }}</td>
                    <td data-label="Method" class="wrap-anywhere">{{ $payment->methodLabel() }}</td>
                    <td data-label="Amount" class="tabular-nums">₱{{ number_format($payment->amount / 100, 2) }}</td>
                    <td data-side="right">
                        <x-tables.badge status :variant="$receipts ? 'success' : 'warning'">{{ $receipts ? 'Paid' : 'For verification' }}</x-tables.badge>
                    </td>
                    <td data-date data-label="Date & time" class="text-slate-500 dark:text-slate-400">
                        {{ $receipts ? $payment->confirmedAt() : ($payment->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? 'Unknown timestamp') }}
                    </td>
                    <td data-card-footer>
                        <x-tables.action icon="file-search" :label="$receipts ? 'View receipt' : 'Verify payment'" data-card-action aria-haspopup="dialog" data-modal-open="review-{{ $payment->id }}" />
                    </td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </x-tables.card>
    @foreach ($payments as $payment)
        @include('admin.payments.review', ['application' => $payment->application])
    @endforeach
</div>
@include('admin.payments.confirm')
@endsection
