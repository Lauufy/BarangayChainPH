<section class="mt-5 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:p-5" aria-labelledby="processing-history-title">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="processing-history-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Processing history</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Recorded actions and decisions for this record.</p>
        </div>
        <span class="text-xs text-slate-500 dark:text-slate-400">Most recent 25 events</span>
    </div>

    @if ($processingHistory->isEmpty())
        <p class="rounded-md bg-slate-50 px-3 py-4 text-sm text-slate-600 dark:bg-slate-800 dark:text-slate-300">No audit events are available for this record.</p>
    @else
        <ol class="divide-y divide-slate-100 dark:divide-slate-800">
            @foreach ($processingHistory as $event)
                <li class="grid gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-4">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $event['action'] }}</p>
                        <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-300">
                            {{ $event['user'] }} · {{ ucfirst($event['role']) }} · {{ $event['module'] }}
                        </p>
                        @if ($event['changes'] !== 'No field values recorded')
                            <p class="mt-1 wrap-break-word text-xs text-slate-500 dark:text-slate-400">{{ $event['changes'] }}</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400 sm:justify-end">
                        <span>{{ ucfirst($event['outcome']) }}</span>
                        <time>{{ $event['date'] ?? 'Timestamp unavailable' }}</time>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</section>
