@extends('layouts.admin')
@section('title', 'Payments')
@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Payments" text="Each row is a payment attempt. Date filters and sorting use the creation time in Manila.">
            <a href="{{ route('admin.payments.counter') }}" class="inline-flex h-10 items-center rounded-lg bg-(--blue-600) px-4 text-sm font-semibold text-white">Payment counter</a>
        </x-admin.page-header>

        @if ($errors->any())
            <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $errors->first() }}</p>
        @endif

        <x-tables.card live-query="payments" :paginator="$payments" :searchable="false" :query-params="$params" item-label="payments">
            <x-tables.toolbar key="payments" :date-action="route('admin.payments.index')" :date-params="$params"
                :search="true" search-placeholder="Search applicant or reference"
                :filters="[
                    ['name' => 'status', 'param' => 'status', 'label' => 'Status', 'title' => 'Payment status', 'allLabel' => 'All statuses', 'options' => $statuses],
                    ['name' => 'method', 'param' => 'method', 'label' => 'Method', 'title' => 'Payment method', 'allLabel' => 'All methods', 'options' => $methods],
                ]" />
            <x-tables.table :heads="['Applicant', 'Service', 'Created', 'Fee', 'Method', 'Status', 'Actions']"
                :empty="$payments->isEmpty()" message="No matching payments.">
                @foreach ($payments as $payment)
                    @php
                        $application = $payment->serviceRequest;
                    @endphp
                    <x-tables.row :details="false">
                        <td data-person>
                            <p class="font-semibold">{{ $application->applicant_name }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $application->reference_number }}</p>
                        </td>
                        <td data-title>
                            <p>{{ $application->serviceTitle() }}</p>
                            <p class="break-all text-xs text-slate-500 dark:text-slate-400">{{ $payment->reference_number }}</p>
                        </td>
                        <x-tables.detail data-date label="Created">{{ $payment->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—' }}</x-tables.detail>
                        <x-tables.detail always label="Fee" class="tabular-nums">₱{{ $payment->amount }}</x-tables.detail>
                        <x-tables.detail always label="Method">{{ $methods[$payment->method] ?? '—' }}</x-tables.detail>
                        <td data-side="right">
                            <x-tables.badge :variant="match ($payment->status->value) {
                                'paid', 'waived' => 'success', 'failed', 'expired' => 'danger',
                                'pending', 'unpaid' => 'warning', default => 'neutral'
                            }">{{ $payment->status->name }}</x-tables.badge>
                            @if ($payment->refund_status === 'pending')
                                <span class="block text-xs">Refund pending</span>
                            @endif
                        </td>
                        <x-tables.detail side="full">
                            <div class="flex flex-wrap gap-3 text-sm font-semibold underline">
                                <a aria-haspopup="dialog" href="{{ route('admin.payments.index', $params + ['page' => $payments->currentPage(), 'detail' => $payment->id]) }}">Details</a>
                                @if ($payment->hasReceipt())
                                    <a href="{{ route('payments.receipt', $payment) }}">Receipt</a>
                                @endif
                            </div>
                        </x-tables.detail>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
        </x-tables.card>
    </div>

    @if ($detail)
        <x-admin.modal id="payment-details" title="Payment details" :open="true" :trap-focus="true" size="max-w-xl">
            @php
                $date = fn ($time) => $time?->timezone('Asia/Manila')->format('M j, Y g:i A');
                $fields = [
                    'Payment reference' => $detail->reference_number,
                    'Application' => $detail->serviceRequest->reference_number,
                    'Applicant' => $detail->serviceRequest->applicant_name,
                    'Service' => $detail->serviceRequest->serviceTitle(),
                    'Status' => $detail->status->name,
                    'Fee' => '₱'.$detail->amount,
                    'Method' => $methods[$detail->method] ?? null,
                    'Created' => $date($detail->created_at),
                    'Paid' => $detail->paidDate(),
                    'Collected by' => $detail->collector?->name,
                    'Cash received' => $detail->amount_received !== null ? '₱'.$detail->amount_received : null,
                    'Change' => $detail->change !== null ? '₱'.$detail->change : null,
                    'Waived' => $date($detail->waived_at),
                    'Waiver reason' => $detail->waiver_reason,
                    'Refund status' => $detail->refund_status,
                    'Refund reference' => $detail->refund_reference,
                    'Refunded' => $date($detail->refunded_at),
                    'Refund reason' => $detail->refund_reason,
                ];
            @endphp
            <dl class="divide-y divide-slate-200 px-5 text-sm dark:divide-slate-700">
                @foreach ($fields as $label => $value)
                    @if ($value !== null)
                        <div class="flex flex-wrap justify-between gap-2 py-3">
                            <dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                            <dd class="min-w-0 wrap-anywhere font-medium">{{ $value }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
            <x-slot:footer>
                <div class="flex flex-wrap items-center justify-end gap-4 text-sm font-semibold">
                    <a class="underline" href="{{ route('admin.payments.counter', ['reference' => $detail->serviceRequest->reference_number]) }}">Payment counter</a>
                    @if ($detail->hasReceipt())
                        <a class="underline" href="{{ route('payments.receipt', $detail) }}">Download Receipt</a>
                    @endif
                    <x-form.button data-modal-close color="blue">Close</x-form.button>
                </div>
            </x-slot:footer>
        </x-admin.modal>
    @endif
@endsection
