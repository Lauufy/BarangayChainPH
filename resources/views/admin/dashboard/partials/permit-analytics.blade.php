<section class="{{ $panel }} min-w-0 p-4" aria-labelledby="permit-analytics-heading">
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <h2 id="permit-analytics-heading" class="{{ $panelTitle }}">Permit Analytics</h2>
        <x-tables.action label="View Reports" icon="file-search" :text-only="true"
            :href="route('admin.reports.index', ['tab' => 'requests', 'from' => $permitAnalytics['from'], 'to' => $permitAnalytics['to']])" />
    </div>
    <p class="{{ $muted }} mt-0.5 text-xs">Last 30 days by submission date</p>

    <dl class="mt-3 grid grid-cols-2 gap-2.5">
        <div class="min-w-0 rounded-xl border border-slate-200 bg-slate-50 p-2.5 dark:border-white/10 dark:bg-white/5">
            <dt class="{{ $muted }} text-xs">Approval rate</dt>
            <dd class="{{ $ink }} mt-0.5 text-lg font-semibold tabular-nums">
                @if ($permitAnalytics['approval_rate'] !== null)
                    {{ number_format($permitAnalytics['approval_rate'], 1) }}%
                    <x-admin.share-bar :share="$permitAnalytics['approval_rate']" color="bg-emerald-500" class="mt-1.5" />
                @else
                    <span class="{{ $muted }} text-xs font-normal">No decisions yet</span>
                @endif
            </dd>
        </div>
        <div class="min-w-0 rounded-xl border border-slate-200 bg-slate-50 p-2.5 dark:border-white/10 dark:bg-white/5">
            <dt class="{{ $muted }} text-xs">Average time to decision</dt>
            <dd class="{{ $ink }} mt-0.5 text-lg font-semibold tabular-nums">
                @if ($permitAnalytics['average_processing_hours'] !== null)
                    {{ number_format($permitAnalytics['average_processing_hours'], 2) }} <span class="text-xs font-normal">hrs</span>
                @else
                    <span class="{{ $muted }} text-xs font-normal">No recorded times</span>
                @endif
            </dd>
        </div>
    </dl>

    <div class="mt-4 border-t border-slate-100 pt-3 dark:border-white/10">
        <div class="flex flex-wrap items-baseline justify-between gap-x-2">
            <h3 id="requested-services-heading" class="{{ $ink }} text-sm font-semibold">Most requested services</h3>
            @if ($permitAnalytics['top_services'] !== [])
                <span class="{{ $muted }} text-xs">Share of requests</span>
            @endif
        </div>
        @if ($permitAnalytics['top_services'] === [])
            <p class="{{ $muted }} mt-2 text-sm">No permit requests in this period.</p>
        @else
            <ol class="mt-2 space-y-1.5" aria-labelledby="requested-services-heading" role="list">
                @foreach ($permitAnalytics['top_services'] as $service)
                    <li class="rounded-lg bg-slate-50 px-2.5 py-2 dark:bg-white/5">
                        <div class="flex items-start justify-between gap-2 text-xs">
                            <span class="{{ $ink }} flex min-w-0 items-start gap-1.5 font-medium">
                                <span class="grid size-4 shrink-0 place-items-center rounded bg-blue-100 text-blue-800 dark:bg-blue-400/20 dark:text-blue-200" aria-hidden="true">{{ $loop->iteration }}</span>
                                <span class="min-w-0 wrap-anywhere">{{ $service['label'] }}</span>
                            </span>
                            <span class="{{ $ink }} shrink-0 text-right font-semibold tabular-nums">
                                {{ number_format($service['value']) }}<span class="sr-only"> requests</span>
                                <span class="{{ $muted }} ms-0.5 font-normal">({{ number_format($service['share'], 1) }}%)</span>
                            </span>
                        </div>
                        <x-admin.share-bar :share="$service['share']" class="mt-1.5" />
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</section>
