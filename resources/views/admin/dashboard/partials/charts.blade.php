<div class="grid grid-cols-1 gap-4 @min-[45rem]:grid-cols-[minmax(0,2fr)_minmax(14rem,1fr)]">
    <section class="{{ $panel }} min-w-0 p-3 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="{{ $panelTitle }}">Permit Requests This Year</h2>
                <p class="{{ $muted }} mt-0.5 text-xs">Requests from all services</p>
            </div>
            <x-admin.stat-card label="Last 12 months" :value="number_format($participationTotal)"
                class="rounded-xl border border-slate-200 dark:border-white/10" />
        </div>
        <div class="relative mt-4 h-56 w-full min-w-0 sm:h-64">
            <canvas data-report-chart="trend" data-labels="{{ json_encode($participation['labels']) }}"
                data-values="{{ json_encode($participation['values']) }}" aria-label="Permit requests per month" role="img"></canvas>
        </div>
        <noscript>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">Permit requests per month</caption>
                    <thead>
                        <tr class="{{ $muted }}">
                            @foreach ($participation['labels'] as $label)
                                <th scope="col" class="px-2 py-2 font-medium">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="{{ $ink }} font-semibold tabular-nums">
                            @foreach ($participation['values'] as $value)
                                <td class="px-2 py-2">{{ number_format($value) }}</td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        </noscript>
    </section>

    <section class="{{ $panel }} flex min-w-0 flex-col p-3 sm:p-5">
        <h2 class="{{ $panelTitle }}">Request Status</h2>
        <p class="{{ $muted }} mt-0.5 text-xs">All permit requests</p>
        @if ($requestStatusTotal > 0)
            <div class="relative mx-auto mt-3 min-h-36 w-full max-w-72 flex-1 sm:min-h-40">
                <div class="absolute inset-0">
                    <canvas data-report-chart="status" data-semicircle data-external-legend
                        data-labels="{{ json_encode(['Approved', 'In progress', 'Rejected', 'Cancelled']) }}"
                        data-values="{{ json_encode(array_values($requestStatus)) }}"
                        aria-label="Permit requests by status" role="img"></canvas>
                </div>
            </div>
        @else
            <p class="{{ $muted }} flex min-h-36 flex-1 items-center justify-center text-sm sm:min-h-40">No requests yet.</p>
        @endif
        <ul class="mt-3 space-y-1.5 border-t border-slate-100 pt-3 text-sm dark:border-white/10">
            @foreach ([['Approved', $requestStatus['approved'], 'bg-emerald-500'], ['In progress', $requestStatus['in_progress'], 'bg-amber-500'], ['Rejected', $requestStatus['rejected'], 'bg-red-500'], ['Cancelled', $requestStatus['cancelled'], 'bg-slate-400']] as [$name, $count, $color])
                <li class="grid grid-cols-[minmax(0,1fr)_3rem_minmax(2rem,max-content)] items-center gap-2">
                    <span class="{{ $muted }} flex items-center gap-2">
                        <span class="{{ $color }} size-2 shrink-0 rounded-full" aria-hidden="true"></span>{{ $name }}
                    </span>
                    <x-admin.share-bar :share="$requestStatusTotal > 0 ? $count / $requestStatusTotal * 100 : 0" :color="$color" />
                    <span class="{{ $ink }} text-right font-semibold tabular-nums">{{ number_format($count) }}</span>
                </li>
            @endforeach
        </ul>
    </section>
</div>
