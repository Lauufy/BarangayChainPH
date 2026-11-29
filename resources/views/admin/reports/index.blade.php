@extends('layouts.admin')

@section('title', 'Reports & Analytics')

@push('page-scripts')
    @vite('resources/js/reports.js')
@endpush

@section('content')
    @php
        $ledgerBtn =
            'inline-flex h-10 items-center whitespace-nowrap rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700';
        $reportTabs = [
            'requests' => 'Service Requests',
            'citizens' => 'Citizens & KYC',
            'verification' => 'Verification & Ledger',
            'staff' => 'Staff Performance',
        ];
    @endphp

    @if ($isStaff)
        <div class="admin-module space-y-5">
            <x-admin.page-header title="Reports & Analytics"
                text="A clear view of service delivery and document verification." />
            <section aria-label="My staff access metrics" class="{{ $statBox }} lg:grid-cols-4">
                @foreach ([['My workload', $staffAccess['my_workload'], 'Your cases opened in the last 30 days'], ['Requests awaiting action', $staffAccess['awaiting_action'], 'Pending or in progress'], ['Identity reviews in queue', $staffAccess['identity_reviews_in_queue'], 'Submissions awaiting a decision'], ['Oldest pending request age', $staffAccess['oldest_pending_age_days'] === null ? '—' : $days($staffAccess['oldest_pending_age_days']), 'Time since submission']] as [$metricLabel, $metricValue, $metricSubtitle])
                    <x-admin.stat-card :label="$metricLabel" :value="$metricValue" :subtitle="$metricSubtitle" />
                @endforeach
            </section>
        </div>
    @else
        <div class="admin-module space-y-5" data-reports-page>
            <x-admin.page-header title="Reports & Analytics"
                text="A clear view of service delivery and document verification.">

                {{-- Filters dropdown --}}
                <div class="items-center justify-between gap-3">
                    <details class="relative" @if ($errors->any()) open @endif>
                        <summary
                            class="{{ $focus }} inline-flex h-10 cursor-pointer list-none items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 text-sm font-medium text-slate-800 transition marker:content-none hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden">
                            <svg class="size-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M22 3H2l8 9.46V19l4 2v-8.54z" />
                            </svg>
                            Filters
                        </summary>
                        <div
                            class="absolute right-0 z-30 mt-2 max-h-[80vh] w-[min(90vw,40rem)] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 text-left shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            @if ($errors->any())
                                <p role="alert" class="mb-3 text-sm text-rose-700 dark:text-rose-300">Please correct the
                                    filters.</p>
                            @endif
                            <form method="GET" action="{{ route('admin.reports.index') }}" class="space-y-4"
                                data-report-filter-form>
                                @if ($fullPage)
                                    <input type="hidden" name="full" value="1">
                                    <input type="hidden" name="tab" value="{{ $activeTab }}">
                                @endif
                                <div class="flex flex-wrap gap-2" role="group" aria-label="Date presets">
                                    @foreach (['today' => 'Today', 'week' => 'This Week', 'month' => 'This Month', 'last30' => 'Last 30 Days', 'quarter' => 'This Quarter', 'year' => 'This Year'] as $preset => $presetLabel)
                                        <button type="button" data-report-preset="{{ $preset }}"
                                            class="{{ $focus }} rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">{{ $presetLabel }}</button>
                                    @endforeach
                                </div>

                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label for="report-from"
                                            class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">From
                                            (custom range)</label>
                                        <input id="report-from" name="from" type="date"
                                            value="{{ $filters['from']->toDateString() }}" required class="admin-field">
                                        @error('from')
                                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="report-to"
                                            class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">To</label>
                                        <input id="report-to" name="to" type="date"
                                            value="{{ $filters['to']->toDateString() }}" required class="admin-field">
                                        @error('to')
                                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="report-permit-type" class="{{ $label }}">Permit type</label>
                                        <select id="report-permit-type" name="permit_type" class="admin-field">
                                            <option value="">All permit types</option>
                                            @foreach (config('barangay_services.services') as $service)
                                                <option value="{{ $service['type'] }}" @selected($filters['permit_type'] === $service['type'])>
                                                    {{ $service['title'] }}</option>
                                            @endforeach
                                        </select>
                                        @error('permit_type')
                                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="report-grouping"
                                            class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Grouping</label>
                                        <select id="report-grouping" name="grouping" class="admin-field">
                                            @foreach (['daily' => 'Daily', 'monthly' => 'Monthly', 'yearly' => 'Yearly'] as $value => $title)
                                                <option value="{{ $value }}" @selected($filters['grouping'] === $value)>
                                                    {{ $title }}</option>
                                            @endforeach
                                        </select>
                                        @error('grouping')
                                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <a href="{{ route('admin.reports.index', $fullPage ? ['full' => 1] : []) }}" data-report-reset
                                        class="{{ $focus }} rounded-lg px-3 py-2 text-sm font-medium text-slate-600 underline underline-offset-2 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white">Reset
                                        filters</a>
                                    <button type="submit" class="{{ $focus }} {{ $ledgerBtn }}">Apply
                                        filters</button>
                                </div>
                            </form>
                        </div>
                    </details>
                </div>

                {{-- Export dropdown (CSV, Excel, PDF) --}}
                <div class="items-center justify-between gap-3">
                    <details class="relative" data-export-menu>
                        <summary
                            class="{{ $focus }} inline-flex h-10 cursor-pointer list-none items-center gap-2 whitespace-nowrap rounded-lg bg-blue-900 px-4 text-sm font-semibold text-white shadow-sm transition marker:content-none hover:bg-blue-800 [&::-webkit-details-marker]:hidden">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                <polyline points="7 10 12 15 17 10" />
                                <line x1="12" y1="15" x2="12" y2="3" />
                            </svg>
                            Export
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="6 9 12 15 18 9" />
                            </svg>
                        </summary>

                        <div
                            class="absolute right-0 z-30 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            @foreach (['csv' => 'CSV (opens in Excel)', 'xlsx' => 'Excel (.xlsx)', 'pdf' => 'PDF'] as $format => $formatLabel)
                                <a href="{{ route('admin.exports.show', ['module' => 'reports', 'format' => $format] + $exportQuery) }}"
                                    data-title="Export this report?"
                                    data-text="The file may contain personal information. Keep it safe and share it only with authorized people."
                                    onclick="event.preventDefault(); var a = this; a.closest('details').removeAttribute('open'); tConfirmation({ title: a.dataset.title, text: a.dataset.text, confirmLabel: 'Yes, export' }).then(function (ok) { if (ok) window.location = a.href; });"
                                    class="{{ $focus }} block px-4 py-2.5 text-sm font-medium text-slate-800 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">
                                    {{ $formatLabel }}
                                </a>
                            @endforeach
                        </div>
                    </details>
                </div>
            </x-admin.page-header>

            @if ($fullPage)
                @include('admin.reports.partials.pulse', $pulseData)
            @else
                <x-lazy
                    :url="route('admin.reports.sections.pulse', request()->query())"
                    :fallback-url="route('admin.reports.index', array_merge(request()->query(), ['full' => 1]))"
                    trigger="load"
                    skeleton="stat"
                    scope="reports"
                />
            @endif

            <div data-report-tabs>
                @if ($fullPage)
                    <nav class="flex flex-wrap gap-2 border-b border-slate-200 dark:border-slate-700"
                        aria-label="Report sections">
                        @foreach ($reportTabs as $tab => $tabLabel)
                            <a href="{{ route('admin.reports.index', array_merge(request()->query(), ['full' => 1, 'tab' => $tab])) }}"
                                @if ($tab === $activeTab) aria-current="page" @endif
                                class="{{ $focus }} {{ $tab === $activeTab ? 'border-blue-600 text-blue-700 dark:border-blue-400 dark:text-blue-300' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white' }} -mb-px border-b-2 px-3 py-3 text-sm font-medium transition">
                                {{ $tabLabel }}
                            </a>
                        @endforeach
                    </nav>

                    <section id="reports-panel-{{ $activeTab }}" class="py-1">
                        @include('admin.reports.tabs.' . $activeTab, $activeTabData)
                    </section>
                @else
                    <div class="flex flex-wrap gap-2 border-b border-slate-200 dark:border-slate-700" role="tablist"
                        aria-label="Report sections">
                        @foreach ($reportTabs as $tab => $tabLabel)
                            <button id="reports-tab-button-{{ $tab }}" type="button" role="tab"
                                aria-controls="reports-panel-{{ $tab }}"
                                aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                tabindex="{{ $loop->first ? '0' : '-1' }}" data-report-tab="{{ $tab }}"
                                data-report-url="{{ route('admin.reports.tabs', ['tab' => $tab]) }}"
                                class="{{ $focus }} {{ $loop->first ? 'border-blue-600 text-blue-700 dark:border-blue-400 dark:text-blue-300' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white' }} -mb-px border-b-2 px-3 py-3 text-sm font-medium transition">
                                {{ $tabLabel }}
                            </button>
                        @endforeach
                    </div>

                    @foreach (array_keys($reportTabs) as $tab)
                        <section id="reports-panel-{{ $tab }}" role="tabpanel"
                            aria-labelledby="reports-tab-button-{{ $tab }}" tabindex="0"
                            data-report-panel="{{ $tab }}" @if ($tab !== 'requests') hidden @endif>
                            <div data-report-loading hidden aria-live="polite" class="space-y-4 py-5">
                                <x-skeleton.stat class="lg:grid-cols-4" />
                                <x-skeleton.block height="h-64" />
                            </div>
                            <div data-report-error hidden role="alert"
                                class="my-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                                <span>The report section could not be loaded.</span>
                                <button type="button" data-report-retry
                                    class="{{ $focus }} rounded-lg border border-rose-300 px-3 py-1.5 font-semibold dark:border-rose-700">Retry</button>
                            </div>
                            <div data-report-content></div>
                        </section>
                    @endforeach
                @endif
            </div>
        </div>
    @endif
@endsection