@php
    $severityClasses = [
        'critical' => 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
        'positive' => 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200',
        'info' => 'border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-200',
    ];
    $severityOrder = ['critical' => 0, 'warning' => 1, 'info' => 2, 'positive' => 3];
    $sortedInsights = collect($insights)->sortBy(fn ($item) => $severityOrder[$item['severity'] ?? 'info'] ?? 2);
@endphp

@if ($sortedInsights->isNotEmpty())
    <section aria-label="Insights" class="space-y-2">
        @foreach ($sortedInsights as $insight)
            @php $severity = $insight['severity'] ?? 'info'; @endphp
            <article class="{{ $severityClasses[$severity] ?? $severityClasses['info'] }} flex flex-wrap items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm">
                <div class="min-w-0 flex-1">
                    <h3 class="font-semibold"><span class="sr-only">{{ ucfirst($severity) }}: </span>{{ $insight['title'] ?? ucfirst($severity) }}</h3>
                    <p class="mt-1">{{ $insight['message'] }}</p>
                    @if (! empty($insight['stats']))
                        <dl class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs">
                            @foreach ($insight['stats'] as $statName => $statValue)
                                <div><dt class="inline opacity-75">{{ $statName }}:</dt> <dd class="inline font-semibold tabular-nums">{{ $statValue }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </div>
                @if (! empty($insight['link']))
                    <a href="{{ $insight['link'] }}" class="{{ $focus }} shrink-0 font-semibold underline underline-offset-2">{{ $insight['action'] ?? 'Review' }}</a>
                @endif
            </article>
        @endforeach
    </section>
@endif

<section aria-label="Report pulse" class="{{ $statBox }} min-[420px]:grid-cols-2 xl:grid-cols-4">
    <x-admin.stat-card label="Service Requests" :value="$pulse['requests']['total']"
        :subtitle="number_format($pulse['requests']['approved_rate'], 1) . '% approved · ' . ($pulse['requests']['average_processing_hours'] === null ? '—' : number_format($pulse['requests']['average_processing_hours'], 2) . ' hrs avg')"
        :href="($fullPage ?? false) ? route('admin.reports.index', array_merge(request()->query(), ['full' => 1, 'tab' => 'requests'])) : '#requests'"
        data-report-open-tab="requests" />
    <x-admin.stat-card label="Verified Citizens" :value="$pulse['citizens']['verified']"
        :subtitle="$pulse['citizens']['pending'] . ' pending KYC'"
        :href="($fullPage ?? false) ? route('admin.reports.index', array_merge(request()->query(), ['full' => 1, 'tab' => 'citizens'])) : '#citizens'"
        data-report-open-tab="citizens" />
    <x-admin.stat-card label="Document Integrity"
        :value="$pulse['documents']['verification_attempts'] ? number_format($pulse['documents']['valid_rate'], 1) . '%' : '—'"
        :subtitle="$pulse['documents']['issued'] . ' issued · ' . $pulse['documents']['revoked'] . ' revoked'"
        :href="($fullPage ?? false) ? route('admin.reports.index', array_merge(request()->query(), ['full' => 1, 'tab' => 'verification'])) : '#verification'"
        data-report-open-tab="verification" />
    <x-admin.stat-card label="Blockchain Ledger"
        :value="$pulse['blockchain']['confirmed'] . ' / ' . $pulse['blockchain']['total']"
        :subtitle="$pulse['blockchain']['failed'] . ' failed · ' . $pulse['blockchain']['revoked'] . ' revoked'"
        :href="($fullPage ?? false) ? route('admin.reports.index', array_merge(request()->query(), ['full' => 1, 'tab' => 'verification'])) : '#verification'"
        data-report-open-tab="verification" />
</section>
