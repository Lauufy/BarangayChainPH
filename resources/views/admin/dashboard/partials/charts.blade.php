<div class="grid grid-cols-1 gap-4 sm:gap-6 xl:grid-cols-3">
    <section class="{{ $panel }} min-w-0 p-3 sm:p-5 xl:col-span-2">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 class="{{ $panelTitle }}">Permit Requests This Year</h2>
                <p class="{{ $muted }} mt-0.5 text-xs">Requests from all services</p>
            </div>
            <x-admin.stat-card label="Last 12 months" subtitle="Permit requests submitted" :value="number_format($participationTotal)" />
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

    <section class="{{ $panel }} min-w-0 p-3 sm:p-5">
        <h2 class="{{ $panelTitle }}">Request Status</h2>
        <p class="{{ $muted }} mt-0.5 text-xs">All permit requests</p>
        @if ($requestStatusTotal > 0)
            <div class="relative mx-auto mt-4 h-44 max-w-48">
                <canvas data-report-chart="citizens" data-external-legend
                    data-labels="{{ json_encode(['Approved', 'In progress', 'Rejected', 'Cancelled']) }}"
                    data-values="{{ json_encode(array_values($requestStatus)) }}"
                    aria-label="Permit requests by status" role="img"></canvas>
            </div>
        @else
            <p class="{{ $muted }} py-12 text-center text-sm">No requests yet.</p>
        @endif
        <ul class="mt-4 space-y-2 text-sm">
            @foreach ([['Approved', $requestStatus['approved'], 'bg-(--green-500)'], ['In progress', $requestStatus['in_progress'], 'bg-(--amber-500)'], ['Rejected', $requestStatus['rejected'], 'bg-(--red-500)'], ['Cancelled', $requestStatus['cancelled'], 'bg-(--gray-400)']] as [$name, $count, $dot])
                <li class="flex items-center justify-between">
                    <span class="{{ $muted }} flex items-center gap-2">
                        <span class="{{ $dot }} h-2 w-2 rounded-full"></span>{{ $name }}
                    </span>
                    <span class="{{ $ink }} font-semibold tabular-nums">{{ number_format($count) }}</span>
                </li>
            @endforeach
        </ul>
    </section>
</div>
