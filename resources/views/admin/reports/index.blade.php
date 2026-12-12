@extends('layouts.admin')

@section('title', 'Reports & Analytics')

@push('page-scripts')
    @vite('resources/js/reports.js')
@endpush

@section('content')
    <div class="admin-module space-y-5" @unless ($isStaff) data-reports-page @endunless>
        @if ($isStaff)
            <x-admin.page-header title="Reports & Analytics" text="A clear view of your workload and review queues." />
            <x-tables.card :searchable="false" :per-page-options="[]">
                <x-tables.toolbar key="report-my-workload" title="My workload" />
                <x-tables.table :heads="['Metric', 'Value', 'Description']">
                    @foreach ([['My workload', $staffAccess['my_workload'], 'Your cases opened in the last 30 days'], ['Requests awaiting action', $staffAccess['awaiting_action'], 'Pending or in progress'], ['Identity reviews in queue', $staffAccess['identity_reviews_in_queue'], 'Submissions awaiting a decision'], ['Oldest pending request age', $staffAccess['oldest_pending_age_days'] === null ? '—' : $days($staffAccess['oldest_pending_age_days']), 'Time since submission']] as [$metric, $value, $description])
                        <x-tables.row>
                            <td data-title>{{ $metric }}</td>
                            <td data-label="Value">{{ $value }}</td>
                            <td data-label="Description">{{ $description }}</td>
                        </x-tables.row>
                    @endforeach
                </x-tables.table>
            </x-tables.card>
        @else
            @php
                $reportTabs = collect(config('reports.categories'))->except('insights')->map(fn (array $category) => $category['label']);
                $permitOptions = collect(config('barangay_services.services'))->pluck('title', 'type')->all();
                $dateLabel = $filters['from']->format('M j, Y') . ' – ' . $filters['to']->format('M j, Y');
            @endphp

            <x-admin.page-header title="Reports & Analytics"
                :text="$dateLabel . ' PHT · ' . ($permitOptions[$filters['permit_type'] ?? ''] ?? 'All permit types') . ' · ' . ucfirst($filters['grouping'])">
                <button type="button" data-modal-open="reportFilters" aria-haspopup="dialog"
                    class="{{ $focus }} inline-flex h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 7h16M7 12h10m-7 5h4" />
                    </svg>
                    Filters
                </button>
                <x-form.button color="blue" class="h-10 py-0!" data-modal-open="reportExport" aria-haspopup="dialog">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3v12m-4-4 4 4 4-4M5 16v4h14v-4" />
                    </svg>
                    Export
                </x-form.button>
            </x-admin.page-header>

            @include('admin.reports.partials.filters')
            @include('admin.reports.partials.export')

            @if ($fullPage)
                @include('admin.reports.partials.pulse', $pulseData)
            @else
                <x-lazy
                    :url="route('admin.reports.sections.pulse', $exportQuery)"
                    :fallback-url="route('admin.reports.index', $exportQuery + ['full' => 1, 'tab' => $activeTab])"
                    trigger="load"
                    skeleton="text" :rows="1"
                    scope="reports"
                />
            @endif

            <div class="min-w-0 space-y-5" data-report-tabs>
                <nav class="overflow-x-auto overflow-y-hidden border-b border-slate-200 dark:border-slate-700"
                    aria-label="Report categories" @unless ($fullPage) role="tablist" @endunless>
                    <div class="flex min-w-max gap-1" @unless ($fullPage) role="presentation" @endunless>
                        @foreach ($reportTabs as $tab => $tabLabel)
                            @php
                                $tabClasses = $focus . ' -mb-px shrink-0 whitespace-nowrap border-b-2 px-3 py-3 text-sm font-medium transition ' .
                                    ($tab === $activeTab ? 'border-blue-600 text-blue-700 dark:border-blue-400 dark:text-blue-300' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white');
                                $tabPage = route('admin.reports.index', $exportQuery + ['full' => 1, 'tab' => $tab]);
                            @endphp
                            @if ($fullPage)
                                <a href="{{ $tabPage }}" class="{{ $tabClasses }}" @if ($tab === $activeTab) aria-current="page" @endif>{{ $tabLabel }}</a>
                            @else
                                <a href="{{ $tabPage }}" id="reports-tab-button-{{ $tab }}" role="tab"
                                    aria-controls="reports-panel-{{ $tab }}"
                                    aria-selected="{{ $tab === $activeTab ? 'true' : 'false' }}"
                                    tabindex="{{ $tab === $activeTab ? '0' : '-1' }}" data-report-tab="{{ $tab }}"
                                    data-report-url="{{ route('admin.reports.tabs', ['tab' => $tab] + $exportQuery) }}"
                                    class="{{ $tabClasses }}">{{ $tabLabel }}</a>
                            @endif
                        @endforeach
                    </div>
                </nav>

                @if ($fullPage)
                    <section id="reports-panel-{{ $activeTab }}">
                        @include('admin.reports.tabs.' . $activeTab, $activeTabData)
                    </section>
                @else
                    @foreach ($reportTabs as $tab => $tabLabel)
                        <section id="reports-panel-{{ $tab }}" role="tabpanel" aria-labelledby="reports-tab-button-{{ $tab }}"
                            tabindex="0" data-report-panel="{{ $tab }}" @if ($tab !== $activeTab) hidden @endif>
                            <div data-report-loading hidden role="status" class="space-y-4">
                                <span class="sr-only">Loading {{ $tabLabel }}</span>
                                <x-skeleton.block height="h-80" />
                                <x-skeleton.table />
                            </div>
                            <div data-report-error hidden role="alert"
                                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                                <span>This report category could not be loaded.</span>
                                <button type="button" data-report-retry class="{{ $focus }} rounded-lg border border-rose-300 px-3 py-1.5 font-semibold dark:border-rose-700">Retry</button>
                            </div>
                            <div data-report-content></div>
                        </section>
                    @endforeach
                    <noscript><a class="underline" href="{{ route('admin.reports.index', $exportQuery + ['full' => 1, 'tab' => $activeTab]) }}">Open report</a></noscript>
                @endif
            </div>
        @endif
    </div>
@endsection
