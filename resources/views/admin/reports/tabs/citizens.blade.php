@php
    $statuses = ['Verified', 'Pending', 'Rejected', 'Unverified'];
    $counts = [$citizens['verified'], $citizens['pending'], $citizens['rejected'], $citizens['unverified']];
    $trend = $citizens['registration_trend'];
@endphp

<div class="min-w-0 space-y-5">
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">
        <article class="{{ $card }} min-w-0 xl:col-span-8">
            <h2 class="{{ $heading }}">Citizen Registrations</h2>
            <p class="{{ $muted }}">{{ ucfirst($filters['grouping']) }} new accounts in the selected period</p>
            <x-partials.chart type="registrations" height="h-64 sm:h-72" unit="citizens"
                :empty="array_sum($trend['values']) === 0" :labels="$trend['labels']"
                :values="$trend['values']" aria="Citizen registrations over time" />
        </article>
        <article class="{{ $card }} min-w-0 xl:col-span-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="{{ $heading }}">Identity Status</h2>
                <span class="{{ $scopeAll }}">All-time</span>
            </div>
            <p class="{{ $muted }}">Current status of all registered citizens</p>
            <x-partials.chart type="citizens" center="citizens" height="h-64 sm:h-72"
                :empty="$citizens['total'] === 0" :labels="$statuses" :values="$counts"
                :aria="'Identity status: ' . $citizens['verified'] . ' verified, ' . $citizens['pending'] . ' pending, ' . $citizens['rejected'] . ' rejected, ' . $citizens['unverified'] . ' unverified'" />
        </article>
    </div>

    <x-tables.card title="Citizen verification and registrations" :searchable="false" :per-page-options="[]" class="w-full min-w-0">
        <x-tables.table :heads="['Metric', 'Value', 'Scope']">
            @php
                $rows = [
                    ['Registered citizens', $citizens['total'], 'All-time'],
                    ['New registrations', array_sum($trend['values']), 'Selected period'],
                    ['Verification completion', $citizens['total'] ? number_format(100 * $citizens['verified'] / $citizens['total'], 1) . '%' : '0%', 'All-time'],
                    ...array_map(fn ($status, $count) => [$status, $count, 'All-time'], $statuses, $counts),
                    ['Identity approval rate', $citizens['review_count'] ? number_format($citizens['approval_rate'], 1) . '%' : 'No decisions', $citizens['review_period_label']],
                    ['Identity rejection rate', $citizens['review_count'] ? number_format($citizens['rejection_rate'], 1) . '%' : 'No decisions', $citizens['review_period_label']],
                ];
            @endphp
            @foreach ($rows as [$metric, $count, $scope])
                <x-tables.row>
                    <td data-title>{{ $metric }}</td>
                    <td data-label="Value" class="tabular-nums">{{ is_int($count) ? number_format($count) : $count }}</td>
                    <td data-label="Scope">{{ $scope }}</td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </x-tables.card>

    <article class="{{ $card }} min-w-0">
        <h2 class="{{ $heading }}">Identity Review Decisions</h2>
        <p class="{{ $muted }}">{{ $citizens['review_period_label'] }} · {{ number_format($citizens['review_count']) }} completed reviews</p>
        <x-partials.chart type="verification-status" unit="reviews" height="h-36"
            :empty="$citizens['review_count'] === 0" :labels="['Approved', 'Rejected']"
            :values="[$citizens['approved_reviews'], $citizens['rejected_reviews']]" aria="Approved and rejected identity reviews" />
    </article>
</div>
