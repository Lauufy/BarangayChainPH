@php
    $filterErrors = $errors->hasAny(['from', 'to', 'permit_type', 'grouping']);
    $filterValue = fn (string $key, string $fallback) => is_string(old($key)) ? old($key) : $fallback;
@endphp

<x-admin.modal id="reportFilters" title="Report filters" trap-focus size="max-w-xl" :open="$filterErrors">
    <form id="reportFilterForm" method="GET" action="{{ route('admin.reports.index') }}" class="space-y-5 p-5 sm:p-6"
        data-report-filter-form data-report-today="{{ today('Asia/Manila')->toDateString() }}">
        @if ($fullPage)
            <input type="hidden" name="full" value="1">
        @endif
        <input type="hidden" name="tab" value="{{ $activeTab }}">
        <x-tables.query-fields :params="\Illuminate\Support\Arr::only($exportQuery, ['transactions_from', 'transactions_to', 'sort'])" />
        <div class="flex flex-wrap gap-2" role="group" aria-label="Date presets">
            @foreach (['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'last30' => 'Last 30 days', 'quarter' => 'This quarter', 'year' => 'This year'] as $preset => $presetLabel)
                <button type="button" data-report-preset="{{ $preset }}" aria-pressed="false"
                    class="{{ $focus }} rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-50 aria-pressed:border-blue-500 aria-pressed:bg-blue-50 aria-pressed:text-blue-800 dark:border-slate-600 dark:hover:bg-slate-800 dark:aria-pressed:bg-blue-950 dark:aria-pressed:text-blue-200">
                    {{ $presetLabel }}
                </button>
            @endforeach
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.input name="from" id="report-from" label="From (PHT)" type="date"
                :value="$filterValue('from', $exportQuery['from'])" :use-old="false" light required />
            <x-form.input name="to" id="report-to" label="To (PHT)" type="date"
                :value="$filterValue('to', $exportQuery['to'])" :use-old="false" light required />
            <x-form.input name="permit_type" id="report-permit-type" label="Permit type" type="select"
                :value="$filterValue('permit_type', $exportQuery['permit_type'] ?? '')"
                :options="$permitOptions" placeholder="All permit types" :use-old="false" light />
            <x-form.input name="grouping" id="report-grouping" label="Chart grouping" type="select"
                :value="$filterValue('grouping', $exportQuery['grouping'])"
                :options="['daily' => 'Daily', 'monthly' => 'Monthly', 'yearly' => 'Yearly']" :use-old="false" light required />
        </div>
        <p class="text-sm text-slate-600 dark:text-slate-300">Permit type applies to request and permit-related data. All-time citizen status counts have their own scope.</p>
    </form>
    <x-slot:footer>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('admin.reports.index', ['tab' => $activeTab] + ($fullPage ? ['full' => 1] : [])) }}"
                data-report-reset class="{{ $focus }} rounded-lg px-2 py-2 text-sm font-semibold underline underline-offset-2">Reset filters</a>
            <x-form.button type="submit" form="reportFilterForm" color="blue" class="h-10 py-0!" loading-text="Applying filters…">Apply filters</x-form.button>
        </div>
    </x-slot:footer>
</x-admin.modal>
