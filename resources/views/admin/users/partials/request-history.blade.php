@php
    $filtered = ($filters['status'] ?? null) || ($filters['from'] ?? null) || ($filters['to'] ?? null) || $history->currentPage() > 1;
@endphp
<div tabindex="0" role="region" aria-label="Request history results"
    class="[&_.tbl]:max-h-80 [&_.tbl]:overscroll-contain [&_table]:min-w-0! [&_table]:table-auto! [&_table]:text-xs!
        [&_td]:wrap-anywhere [&_th]:text-[11px]! sm:[&_th]:px-2! sm:[&_th]:py-2! sm:[&_td]:px-2! sm:[&_td]:py-2.5!
        sm:[&_thead]:bg-white dark:sm:[&_thead]:bg-slate-900">
    <x-tables.table :stacked="true" :empty="$history->isEmpty()" :message="$filtered ? 'No matching requests' : 'No requests yet'"
        :hint="$filtered ? 'Try changing your filters.' : ''"
        :heads="['Reference No.', 'Service / Permit', 'Requested', 'Status', ['label' => 'View', 'align' => 'center']]">
        @foreach ($history as $item)
            <x-tables.row :details="false">
                <td data-label="Reference No." class="tabular-nums" data-stacked-full>{{ $item->reference_number }}</td>
                <td data-label="Service / Permit" data-stacked-full>
                    <span>{{ $item->serviceTitle() }}
                        <span class="mt-0.5 block text-[11px] text-slate-500 dark:text-slate-400">{{ $item->isReissue() ? 'Reissue' : 'New' }}</span>
                    </span>
                </td>
                <td data-label="Date Requested">{{ $item->created_at?->timezone('Asia/Manila')->format('M j, Y') ?? '—' }}</td>
                <td data-label="Status">
                    <x-tables.badge status class="px-2! text-[11px]!" :variant="match ($item->status) {
                        'pending', 'resubmission_required' => 'warning',
                        'processing' => 'info',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'neutral',
                    }">{{ ucfirst(str_replace('_', ' ', $item->status)) }}</x-tables.badge>
                </td>
                <td data-label="Action" class="sm:text-center"><x-tables.action label="View" icon="file-search" :href="route('admin.permits.show', $item)" /></td>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</div>
@if ($history->hasPages())
    <div class="mt-3 flex items-center justify-between gap-2 text-xs">
        <span>Page {{ $history->currentPage() }} of {{ $history->lastPage() }}</span>
        @foreach (['Previous' => -1, 'Next' => 1] as $label => $step)
            <button type="button" class="rounded-md border px-3 py-2 font-medium disabled:opacity-40"
                data-history-page="{{ $history->currentPage() + $step }}"
                @disabled($step < 0 ? $history->onFirstPage() : ! $history->hasMorePages())>{{ $label }}</button>
        @endforeach
    </div>
@endif
