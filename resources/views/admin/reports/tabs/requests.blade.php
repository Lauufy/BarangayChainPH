<div class="mt-2 space-y-4 py-5 px-3 sm:px-6 rounded-lg bg-white dark:bg-slate-900">
    <h3 class="{{ $heading }}">Permit request list</h3>
    <div class="{{ $statBox }} lg:grid-cols-4">
        @foreach ($metricCards as [$metricLabel, $metricValue, $comparisonLabel])
            <x-admin.stat-card :label="$metricLabel" :value="$metricValue" :subtitle="$comparisonLabel"
                :href="route('admin.permits.index')" />
        @endforeach
    </div>
    <div class="{{ $statBox }} lg:grid-cols-3">
        <x-admin.stat-card label="Approval rate"
            :value="$summary['decisions'] > 0 ? number_format($summary['approval_rate'], 1) . '%' : '—'"
            :subtitle="'Of ' . $summary['decisions'] . ' approved or rejected requests'" />
        <x-admin.stat-card label="Overdue applications"
            :value="$summary['overdue'] ?? '—'" subtitle="Past the configured deadline"
            :href="route('admin.permits.index')" />
        <x-admin.stat-card label="Oldest pending request"
            :value="isset($summary['oldest_pending']) ? $days($summary['oldest_pending']['age_days']) : '—'"
            :subtitle="$summary['oldest_pending']['reference'] ?? 'No pending requests'" />
    </div>

    <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
        <article class="{{ $card }} min-w-0 lg:col-span-8">
            <h3 class="{{ $heading }}">Application Trends</h3>
            <p class="{{ $muted }}">{{ ucfirst($trends['granularity']) }} applications</p>
            <x-partials.chart type="trend" :empty="$summary['total'] === 0"
                :labels="$trends['labels']" :values="$trends['total']" unit="requests"
                :aria="'Application trends, ' . $trends['granularity'] . ' grouping'" />
        </article>
        <article class="{{ $card }} min-w-0 lg:col-span-4">
            <h3 class="{{ $heading }}">Application Status</h3>
            <p class="{{ $muted }}">Share of requests by current status</p>
            <x-partials.chart type="status" center="requests" :empty="$summary['total'] === 0"
                :labels="['Pending', 'Corrections required', 'Processing', 'Approved', 'Rejected', 'Cancelled']"
                :values="[$summary['pending'], $summary['resubmission_required'], $summary['processing'], $summary['approved'], $summary['rejected'], $summary['cancelled']]"
                height="h-72" aria="Application status distribution" />
        </article>
        <article class="{{ $card }} min-w-0 lg:col-span-6">
            <h3 class="{{ $heading }}">Most Requested Services</h3>
            <p class="{{ $muted }}">Requests per permit type, highest first</p>
            <x-partials.chart type="permit-type" :empty="$summary['total'] === 0"
                :labels="array_column($by_permit_type, 'label')"
                :values="array_column($by_permit_type, 'value')" unit="requests"
                aria="Applications by permit type" />
        </article>
        <article class="{{ $card }} min-w-0 lg:col-span-6">
            <h3 class="{{ $heading }}">Average Processing Time by Permit Type</h3>
            <p class="{{ $muted }}">Hours from submission to decision</p>
            <x-partials.chart type="processing-by-type" height="h-72" unit="hrs"
                :empty="empty($processing_by_type)"
                :labels="array_column($processing_by_type, 'label')"
                :values="array_column($processing_by_type, 'hours')"
                aria="Average processing time by permit type" />
        </article>
    </div>
</div>
