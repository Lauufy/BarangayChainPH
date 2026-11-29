@props(['type', 'aria', 'labels', 'values' => [], 'datasets' => null, 'empty' => false,
    'height' => 'h-64', 'unit' => '', 'center' => null, 'stacked' => false, 'uniform' => false])

<div data-chart-frame class="relative w-full min-w-0 {{ $height }}">
    @if ($empty)
        <p class="flex h-full items-center justify-center text-sm">No data in this period.</p>
    @else
        <canvas data-report-chart="{{ $type }}" role="img" aria-label="{{ $aria }}"
            data-labels="{{ json_encode($labels) }}" data-values="{{ json_encode($values) }}"
            data-datasets="{{ json_encode($datasets) }}" data-unit="{{ $unit }}"
            @if ($center) data-center-label="{{ $center }}" @endif
            @if ($stacked) data-stacked="true" @endif
            @if ($uniform) data-uniform="true" @endif></canvas>
        <noscript>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">{{ $aria }}</caption>
                    <thead>
                        <tr class="text-slate-500 dark:text-slate-400">
                            <th scope="col" class="px-2 py-2 font-medium">Category</th>
                            @if ($datasets)
                                @foreach ($datasets as $dataset)
                                    <th scope="col" class="px-2 py-2 font-medium">{{ $dataset['label'] }}</th>
                                @endforeach
                            @else
                                <th scope="col" class="px-2 py-2 font-medium">Value</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($labels as $index => $label)
                            <tr class="text-slate-900 dark:text-slate-100">
                                <th scope="row" class="px-2 py-2 font-medium">{{ $label }}</th>
                                @if ($datasets)
                                    @foreach ($datasets as $dataset)
                                        <td class="px-2 py-2 tabular-nums">{{ number_format($dataset['data'][$index] ?? 0) }}</td>
                                    @endforeach
                                @else
                                    <td class="px-2 py-2 tabular-nums">{{ number_format($values[$index] ?? 0) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </noscript>
    @endif
</div>
