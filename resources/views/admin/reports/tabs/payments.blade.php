@php
    $totals = $tables['payment-totals'][1];
    [$heads, $rows] = $tables['payment-breakdown'];
@endphp
<div class="space-y-5">
    <header class="space-y-1">
        <h2 class="{{ $heading }}">Payment totals</h2>
        <p class="{{ $muted }}">Collections, refunds and waivers use their own transaction dates in Manila. Xendit test payments are excluded from cash totals.</p>
    </header>
    @foreach ([array_slice($totals, 0, 3), array_slice($totals, 3, 3), array_slice($totals, 6)] as $group)
        <div class="grid gap-3 {{ count($group) === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }}">
            @foreach ($group as [$label, $value])
                <article class="{{ $card }}">
                    <h3 class="{{ $muted }}">{{ $label }}</h3>
                    <p class="mt-1 break-words text-xl font-bold tabular-nums {{ $heading }}">₱{{ $value }}</p>
                </article>
            @endforeach
        </div>
    @endforeach
    <p class="{{ $muted }}">Outstanding includes the latest unpaid, pending, expired or failed fee on each open application across all dates. Unassigned fees are excluded.</p>
    <x-tables.card :searchable="false" :per-page-options="[]">
        <x-tables.toolbar key="report-payments">
            <x-slot:navigation><h3 class="{{ $heading }}">Collections by service and method (PHP)</h3></x-slot:navigation>
        </x-tables.toolbar>
        <x-tables.table :heads="$heads" :empty="empty($rows)" message="No collections or refunds in this period." hint="Try a different reporting period.">
            @foreach ($rows as $row)
                <x-tables.row :details="false">
                    <td data-title>{{ $row[0] }}</td>
                    <td data-side="right">{{ $row[1] }}</td>
                    @foreach ([2, 3, 4] as $index)
                        <td data-label="{{ $heads[$index] }}" class="tabular-nums">₱{{ $row[$index] }}</td>
                    @endforeach
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </x-tables.card>
    <a class="inline-block text-sm font-semibold underline" href="{{ route('admin.payments.index') }}">View all payment attempts</a>
</div>
