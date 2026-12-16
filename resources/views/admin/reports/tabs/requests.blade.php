@php
    $statuses = ['Pending', 'Corrections required', 'Processing', 'Approved', 'Rejected', 'Cancelled'];
    $statusCounts = [$summary['pending'], $summary['resubmission_required'], $summary['processing'], $summary['approved'], $summary['rejected'], $summary['cancelled']];
    $processingHours = array_column($processing_by_type, 'hours', 'label');
    $trendSeries = [
        ['label' => 'All requests', 'data' => $trends['total']],
        ['label' => 'Approved', 'data' => $trends['approved']],
    ];
@endphp

<div class="min-w-0 space-y-5">
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">
        <article class="{{ $card }} min-w-0 xl:col-span-8">
            <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="{{ $heading }}">Application Trends</h2>
                    <p class="{{ $muted }}">{{ ucfirst($trends['granularity']) }} applications</p>
                </div>
                <p class="flex flex-wrap items-center gap-x-2 text-sm tabular-nums"><strong>{{ number_format($summary['total']) }} requests</strong> <span class="{{ $muted }}">{{ $trendComparison }}</span></p>
            </div>
            <x-partials.chart type="trend" height="h-64 sm:h-72" :empty="$summary['total'] === 0"
                :labels="$trends['labels']" :datasets="$trendSeries" unit="requests"
                :aria="'Application trends, ' . $trends['granularity'] . ' grouping'" />
        </article>
        <article class="{{ $card }} min-w-0 xl:col-span-4">
            <h2 class="{{ $heading }}">Application Status</h2>
            <p class="{{ $muted }}">Share of requests by current status</p>
            <x-partials.chart type="status" center="requests" :empty="$summary['total'] === 0"
                :labels="$statuses" :values="$statusCounts" height="h-64 sm:h-72" aria="Application status distribution" />
        </article>
    </div>

    <x-tables.card title="Permit request list" description="Request volume and average decision time by permit type for the selected period."
        :searchable="false" :per-page-options="[]" class="w-full min-w-0">
        <x-slot:toolbar>
            <a href="{{ route('admin.permits.index') }}" class="{{ $focus }} rounded-md px-2 py-2 text-sm font-semibold text-blue-700 underline underline-offset-4 dark:text-blue-300">Open Permits & Clearances</a>
        </x-slot:toolbar>
        <x-tables.table :heads="['Permit type', 'Requests', 'Average processing time']"
            :empty="$summary['total'] === 0" message="No permit requests in this period.">
            @foreach ($summary['total'] > 0 ? $by_permit_type : [] as $row)
                <x-tables.row>
                    <td data-title>{{ $row['label'] }}</td>
                    <td data-label="Requests" class="tabular-nums">{{ number_format($row['value']) }}</td>
                    <td data-label="Average processing time" class="tabular-nums">{{ isset($processingHours[$row['label']]) ? number_format($processingHours[$row['label']], 2) . ' hrs' : '—' }}</td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
        <p class="{{ $muted }} border-t border-slate-100 px-4 py-3 dark:border-slate-800">
            {{ $summary['decisions'] ? number_format($summary['approval_rate'], 1) . '% approval rate' : 'No completed decisions' }}
            <span aria-hidden="true"> · </span>{{ number_format($summary['overdue']) }} overdue
            @if ($summary['average_processing_hours'] !== null)
                <span aria-hidden="true"> · </span>{{ number_format($summary['average_processing_hours'], 2) }} hrs average processing time
            @endif
            @if ($summary['oldest_pending'])
                <span aria-hidden="true"> · </span>Oldest pending request {{ $days($summary['oldest_pending']['age_days']) }}
            @endif
        </p>
    </x-tables.card>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <article class="{{ $card }} min-w-0">
            <h2 class="{{ $heading }}">Most Requested Services</h2>
            <p class="{{ $muted }}">Requests per permit type, highest first</p>
            <x-partials.chart type="permit-type" :empty="$summary['total'] === 0"
                :labels="array_column($by_permit_type, 'label')" :values="array_column($by_permit_type, 'value')"
                unit="requests" aria="Applications by permit type" />
        </article>
        <article class="{{ $card }} min-w-0">
            <h2 class="{{ $heading }}">Average Processing Time by Permit Type</h2>
            <p class="{{ $muted }}">Hours from submission to decision</p>
            <x-partials.chart type="processing-by-type" unit="hrs" :empty="$processing_by_type === []"
                :labels="array_column($processing_by_type, 'label')" :values="array_column($processing_by_type, 'hours')"
                aria="Average processing time by permit type" />
        </article>
    </div>
</div>
