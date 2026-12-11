@php
    $totals = $staff_performance['totals'];
    $staffRows = $staff_performance['staff'];
    $workload = $staff_performance['workload'];
    $comparison = [
        ['label' => 'Approved', 'data' => array_column($staffRows, 'approved')],
        ['label' => 'Rejected', 'data' => array_column($staffRows, 'rejected')],
    ];
@endphp

<section class="min-w-0 space-y-5" data-report-staff-panel>
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <article class="{{ $card }} min-w-0">
            <h2 class="{{ $heading }}">Performance Comparison</h2>
            <p class="{{ $muted }}">Completed decisions by staff member</p>
            <x-partials.chart type="staff-comparison" stacked unit="decisions" height="h-64 sm:h-72"
                :empty="$staffRows === []" :labels="array_column($staffRows, 'staff_name')"
                :datasets="$comparison" aria="Approved and rejected requests by staff member" />
        </article>
        <article class="{{ $card }} min-w-0">
            <h2 class="{{ $heading }}">Workload Distribution</h2>
            <p class="{{ $muted }}">Open requests assigned to each staff member</p>
            <x-partials.chart type="staff-workload" unit="open" uniform height="h-64 sm:h-72"
                :empty="array_sum($workload['values']) === 0" :labels="$workload['labels']"
                :values="$workload['values']" aria="Open workload by staff member" />
        </article>
    </div>

    <x-tables.card title="Staff decisions" description="Top 10 staff members by decisions completed in the selected period."
        :searchable="false" :per-page-options="[]" class="w-full min-w-0">
        <x-slot:toolbar>
            <x-tables.toolbar key="report-staff-performance" search search-placeholder="Search staff..." />
        </x-slot:toolbar>
        <div data-report-sortable>
            <x-tables.table :heads="['Staff member', 'Processed', 'Approved', 'Rejected', 'Avg. processing time']"
                :empty="$staffRows === []" message="No staff data in this period.">
                @foreach ($staffRows as $staff)
                    <x-tables.row>
                        <td data-title><x-tables.user-cell :name="$staff['staff_name']" /></td>
                        <td data-label="Processed" class="tabular-nums">{{ $staff['processed'] }}</td>
                        <td data-label="Approved" class="tabular-nums">{{ $staff['approved'] }}</td>
                        <td data-label="Rejected" class="tabular-nums">{{ $staff['rejected'] }}</td>
                        <td data-label="Avg. processing time" class="tabular-nums">{{ $staff['average_processing_hours'] === null ? '—' : number_format($staff['average_processing_hours'], 2) . ' hrs' }}</td>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
        </div>
        <p class="{{ $muted }} border-t border-slate-100 px-4 py-3 dark:border-slate-800">
            {{ number_format($totals['pending_workload']) }} open requests
            <span aria-hidden="true"> · </span>{{ number_format($totals['overdue']) }} overdue
            @if ($totals['average_processing_hours'] !== null)
                <span aria-hidden="true"> · </span>{{ number_format($totals['average_processing_hours'], 2) }} hrs average processing time
            @endif
            @if ($staff_performance['unattributed'] > 0)
                <span aria-hidden="true"> · </span>{{ number_format($staff_performance['unattributed']) }} decisions without a recorded processor
            @endif
        </p>
    </x-tables.card>
</section>
