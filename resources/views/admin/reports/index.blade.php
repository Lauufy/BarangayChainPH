@extends('layouts.admin')

@section('title', 'Reports & Analytics')

@push('page-scripts')
    @vite('resources/js/reports.js')
@endpush

@section('content')
    @php
        $ledgerBtn = 'inline-flex h-10 items-center whitespace-nowrap rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700';
        $statBox = 'grid grid-cols-1 min-[420px]:grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900';
        $scopeAll = 'rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300';
        $scopePeriod = 'rounded-full bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 dark:bg-blue-950/50 dark:text-blue-300';
        $days = fn ($count) => $count . ($count == 1 ? ' day' : ' days');
    @endphp

    <div class="admin-module space-y-5" data-reports-page>
        {{-- Page header with export actions (admins only). Export links carry the filters. --}}
        <x-admin.page-header title="Reports & Analytics"
            text="A clear view of service delivery and document verification." export-label="CSV (opens in Excel)"
            :export-url="$isStaff
                ? null
                : route('admin.exports.show', ['module' => 'reports', 'format' => 'csv'] + $exportQuery)">

            @unless ($isStaff)
                @foreach (['xlsx' => 'Excel', 'pdf' => 'PDF'] as $format => $formatLabel)
                    <a href="{{ route('admin.exports.show', ['module' => 'reports', 'format' => $format] + $exportQuery) }}"
                        data-title="Export this report?"
                        data-text="The file may contain personal information. Keep it safe and share it only with authorized people."
                        onclick="event.preventDefault(); var a = this; tConfirmation({ title: a.dataset.title, text: a.dataset.text, confirmLabel: 'Yes, export' }).then(function (ok) { if (ok) window.location = a.href; });"
                        class="inline-flex h-10 items-center gap-2 whitespace-nowrap rounded-lg border border-slate-200 bg-white px-4 text-sm font-medium text-slate-800 shadow-sm transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">{{ $formatLabel }}</a>
                @endforeach
            @endunless
        </x-admin.page-header>

        @if ($isStaff)
            {{-- Staff accounts see workload-only metrics. --}}
            <section aria-label="My staff access metrics" class="{{ $statBox }} lg:grid-cols-4">
                @foreach ([
                    ['My workload', $staffAccess['my_workload'], 'Your cases opened in the last 30 days'],
                    ['Requests awaiting action', $staffAccess['awaiting_action'], 'Pending or in progress'],
                    ['Identity reviews in queue', $staffAccess['identity_reviews_in_queue'], 'Submissions awaiting a decision'],
                    ['Oldest pending request age', $staffAccess['oldest_pending_age_days'] === null ? '—' : $days($staffAccess['oldest_pending_age_days']), 'Time since submission'],
                ] as [$metricLabel, $metricValue, $metricSubtitle])
                    <x-admin.stat-card :label="$metricLabel" :value="$metricValue" :subtitle="$metricSubtitle" />
                @endforeach
            </section>
        @else
            {{-- ───────── Insights, most severe first (only when there is something to show) ───────── --}}
            @if (! empty($insights))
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
                <section aria-label="Insights" class="space-y-2">
                    @foreach ($sortedInsights as $insight)
                        @php
                            $severity = $insight['severity'] ?? 'info';
                        @endphp
                        <article class="{{ $severityClasses[$severity] ?? $severityClasses['info'] }} flex flex-wrap items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-semibold"><span class="sr-only">{{ ucfirst($severity) }}: </span>{{ $insight['title'] ?? ucfirst($severity) }}</h3>
                                </div>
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
                                <a href="{{ $insight['link'] }}"
                                    class="{{ $focus }} shrink-0 font-semibold underline underline-offset-2">{{ $insight['action'] ?? 'Review' }}</a>
                            @endif
                        </article>
                    @endforeach
                </section>
            @endif

            <div class="space-y-3">
                {{-- Period and filters apply to the whole report. --}}
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="{{ $muted }}">{{ $filters['from']->format('M j, Y') }} – {{ $filters['to']->format('M j, Y') }}</p>
                    {{-- Opens by itself when validation fails, so the errors are visible. --}}
                        <details class="relative" @if ($errors->any()) open @endif>
                            <summary
                                class="{{ $focus }} inline-flex h-10 cursor-pointer list-none items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 text-sm font-medium text-slate-800 transition marker:content-none hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden">
                                <svg class="size-4 text-slate-500" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round" aria-hidden="true">
                                    <path d="M22 3H2l8 9.46V19l4 2v-8.54z" />
                                </svg>
                                Filters
                            </summary>
                            <div
                                class="absolute right-0 z-30 mt-2 max-h-[80vh] w-[min(90vw,40rem)] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 text-left shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                @if ($errors->any())
                                    <p role="alert" class="mb-3 text-sm text-rose-700 dark:text-rose-300">Please correct the filters.</p>
                                @endif
                                <form method="GET" action="{{ route('admin.reports.index') }}" class="space-y-4">

                                    <div class="flex flex-wrap gap-2" role="group" aria-label="Date presets">
                                        @foreach (['today' => 'Today', 'week' => 'This Week', 'month' => 'This Month', 'last30' => 'Last 30 Days', 'quarter' => 'This Quarter', 'year' => 'This Year'] as $preset => $presetLabel)
                                            <button type="button" data-report-preset="{{ $preset }}"
                                                class="{{ $focus }} rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">{{ $presetLabel }}</button>
                                        @endforeach
                                    </div>

                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label for="report-from"
                                                class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">From (custom range)</label>
                                            <input id="report-from" name="from" type="date"
                                                value="{{ $filters['from']->toDateString() }}" required
                                                class="admin-field">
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
                                                        <option value="{{ $service['type'] }}" @selected($filters['permit_type'] === $service['type'])>{{ $service['title'] }}</option>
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
                                                    <option value="{{ $value }}" @selected($filters['grouping'] === $value)>{{ $title }}</option>
                                                @endforeach
                                            </select>
                                            @error('grouping')
                                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <a href="{{ route('admin.reports.index') }}"
                                            class="{{ $focus }} rounded-lg px-3 py-2 text-sm font-medium text-slate-600 underline underline-offset-2 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white">Reset filters</a>
                                        <button type="submit"
                                            class="{{ $focus }} {{ $ledgerBtn }}">Apply filters</button>
                                    </div>
                                </form>
                            </div>
                        </details>
                </div>

                {{-- ───────── Service Requests ───────── --}}
                <h2 class="{{ $heading }} pt-2">Service Requests</h2>
                <h3 class="{{ $heading }}">Permit request list</h3>
                <div class="{{ $statBox }} lg:grid-cols-4">
                            @foreach ($metricCards as [$metricLabel, $metricValue, $comparisonLabel])
                                <x-admin.stat-card :label="$metricLabel" :value="$metricValue" :subtitle="$comparisonLabel"
                                    :href="route('admin.permits.index')" />
                            @endforeach
                        </div>
                <div class="{{ $statBox }} lg:grid-cols-3">
                            <x-admin.stat-card label="Approval rate"
                                :value="$summary['decisions'] > 0 ? number_format($summary['approval_rate'], 1) . '%' : '—'"
                                :subtitle="'Of ' . $summary['decisions'] . ' approved or rejected requests'" />
                            <x-admin.stat-card label="Overdue applications"
                                :value="$summary['overdue'] ?? '—'" subtitle="Past the configured deadline"
                                :href="route('admin.permits.index')" />
                            <x-admin.stat-card label="Oldest pending request"
                                :value="isset($summary['oldest_pending']) ? $days($summary['oldest_pending']['age_days']) : '—'"
                                :subtitle="$summary['oldest_pending']['reference'] ?? 'No pending requests'" />
                        </div>
                <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
                            <article class="{{ $card }} min-w-0 lg:col-span-8">
                                <h3 class="{{ $heading }}">Application Trends</h3>
                                <p class="{{ $muted }}">{{ ucfirst($trends['granularity']) }} applications</p>
                                <x-partials.chart type="trend" :empty="$summary['total'] === 0"
                                    :labels="$trends['labels']" :values="$trends['total']" unit="requests"
                                    :aria="'Application trends, ' . $trends['granularity'] . ' grouping'" />
                            </article>
                            <article class="{{ $card }} min-w-0 lg:col-span-4">
                                <h3 class="{{ $heading }}">Application Status</h3>
                                <p class="{{ $muted }}">Share of requests by current status</p>
                                <x-partials.chart type="status" center="requests"
                                    :empty="$summary['total'] === 0"
                                    :labels="['Pending', 'Corrections required', 'Processing', 'Approved', 'Rejected', 'Cancelled']"
                                    :values="[$summary['pending'], $summary['resubmission_required'], $summary['processing'], $summary['approved'], $summary['rejected'], $summary['cancelled']]"
                                    height="h-72" aria="Application status distribution" />
                            </article>
                            <article class="{{ $card }} min-w-0 lg:col-span-6">
                                <h3 class="{{ $heading }}">Most Requested Services</h3>
                                <p class="{{ $muted }}">Requests per permit type, highest first</p>
                                <x-partials.chart type="permit-type" :empty="$summary['total'] === 0"
                                    :labels="array_column($by_permit_type, 'label')"
                                    :values="array_column($by_permit_type, 'value')" unit="requests"
                                    aria="Applications by permit type" />
                            </article>
                            <article class="{{ $card }} min-w-0 lg:col-span-6">
                                <h3 class="{{ $heading }}">Average Processing Time by Permit Type</h3>
                                <p class="{{ $muted }}">Hours from submission to decision</p>
                                @isset($processing_by_type)
                                    <x-partials.chart type="processing-by-type" height="h-72" unit="hrs"
                                        :empty="empty($processing_by_type)"
                                        :labels="array_column($processing_by_type, 'label')"
                                        :values="array_column($processing_by_type, 'hours')"
                                        aria="Average processing time by permit type" />
                                @else
                                    <p class="{{ $muted }} mt-3">Not available yet.</p>
                                @endisset
                            </article>
                </div>

                {{-- ───────── Citizens ───────── --}}
                <h2 class="{{ $heading }} pt-2">Citizens</h2>
                <div class="grid grid-cols-1 gap-3 lg:grid-cols-3" aria-label="Registered citizen metrics">
                    <x-admin.stat-card label="Registered citizens" :value="$citizens['total']" subtitle="Citizen accounts in the system" />
                    <x-admin.stat-card label="Identity Review Rates" :value="$citizens['review_count'] ? number_format($citizens['approval_rate'], 1) . '%' : 'No decisions'"
                        subtitle="Identity verification decisions" />
                    <x-admin.stat-card label="Verification completion"
                        :value="$citizens['total'] ? number_format((($citizens['verified'] / $citizens['total']) * 100), 1) . '%' : '0.0%'"
                        subtitle="Registered citizens marked verified" />
                </div>
                <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
                            <article class="{{ $card }} min-w-0 lg:col-span-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="{{ $heading }}">Identity Status</h3>
                                    <span class="{{ $scopeAll }}">All-time</span>
                                </div>
                                <p class="{{ $muted }}">Every registered citizen account</p>
                                <x-partials.chart type="citizens" center="citizens" height="h-72"
                                    :empty="$citizens['total'] === 0"
                                    :labels="['Verified', 'Pending', 'Rejected', 'Unverified']"
                                    :values="[$citizens['verified'], $citizens['pending'], $citizens['rejected'], $citizens['unverified']]"
                                    :aria="'Identity status: ' . $citizens['verified'] . ' verified, ' . $citizens['pending'] . ' pending, ' . $citizens['rejected'] . ' rejected, ' . $citizens['unverified'] . ' unverified'" />
                            </article>
                            <article class="{{ $card }} min-w-0 lg:col-span-8">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="{{ $heading }}">Citizen Registrations</h3>
                                    <span class="{{ $scopePeriod }}">Selected period</span>
                                </div>
                                <p class="{{ $muted }}">New accounts, {{ $filters['grouping'] }}</p>
                                @isset($citizens['registration_trend'])
                                    <x-partials.chart type="registrations" height="h-72" unit="citizens"
                                        :empty="array_sum($citizens['registration_trend']['values']) === 0"
                                        :labels="$citizens['registration_trend']['labels']"
                                        :values="$citizens['registration_trend']['values']"
                                        aria="Citizen registrations over time" />
                                @else
                                    <p class="{{ $muted }} mt-3">Not available yet.</p>
                                @endisset
                            </article>
                </div>
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                    <x-admin.stat-card label="Identity approval rate"
                        :value="$citizens['review_count'] ? number_format($citizens['approval_rate'], 1) . '%' : 'No decisions'"
                        :subtitle="$citizens['review_count'] ? $citizens['review_period_label'] . ' · ' . $citizens['review_count'] . ' reviewed decisions' : $citizens['review_period_label']" />
                </div>

                {{-- ───────── Verification ───────── --}}
                <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                    <h2 class="{{ $heading }}">Blockchain Transactions</h2>
                    <a href="{{ route('admin.blockchain-ledger.index') }}" class="{{ $focus }} {{ $ledgerBtn }}">Open ledger</a>
                </div>
                <h3 class="{{ $heading }}">Document Verification</h3>
                <div class="{{ $statBox }} lg:grid-cols-5">
                                    <x-admin.stat-card label="Documents Issued" subtitle="Issued in the selected period" :value="$documents['documents_issued']" />
                                    <x-admin.stat-card label="Verification attempts" subtitle="Logged submissions in the period" :value="$documents['verification_attempts']" />
                                    <x-admin.stat-card label="Valid rate" :subtitle="$documents['verification_attempts'] ? 'Share of attempts that passed' : 'No attempts'" :value="$documents['verification_attempts'] ? number_format($documents['valid_rate'], 1) . '%' : '—'" />
                                    <x-admin.stat-card label="Documents Revoked" subtitle="Revoked in the selected period" :value="$documents['documents_revoked']" />
                                    <x-admin.stat-card label="Never verified" subtitle="Issued, no logged attempt" :value="$documents['without_verification'] ?? '—'" />
                                </div>
                <p class="{{ $muted }}">Blockchain transactions confirm a record was written to the ledger, not that a document passed verification.</p>
                <div class="{{ $statBox }} lg:grid-cols-5">
                                    <x-admin.stat-card label="Total" subtitle="All transaction statuses" :value="$blockchain['total']" />
                                    @foreach ([['Successful', $blockchain['successful'], 'bg-emerald-600'], ['Failed', $blockchain['failed'], 'bg-rose-600'], ['Pending', $blockchain['pending'], 'bg-amber-500'], ['Revoked', $blockchain['revoked'], 'bg-slate-500']] as [$stateLabel, $stateCount, $stateColor])
                                        <x-admin.stat-card :label="$stateLabel" :value="$stateCount" subtitle="Ledger transactions">
                                            <x-slot:icon><span class="{{ $stateColor }} size-2 rounded-full"></span></x-slot:icon>
                                        </x-admin.stat-card>
                                    @endforeach
                                </div>
                <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
                    <article class="{{ $card }} min-w-0 lg:col-span-4">
                        <h3 class="{{ $heading }}">Verification Attempts by Result</h3>
                        <x-partials.chart type="documents" center="attempts"
                                        :empty="($documents['valid'] + $documents['invalid'] + $documents['revoked'] + $documents['other']) === 0"
                                        :labels="['Valid', 'Invalid', 'Revoked', 'Other']"
                                        :values="[$documents['valid'], $documents['invalid'], $documents['revoked'], $documents['other']]"
                                        aria="Verification attempts by result" />
                    </article>
                    <article class="{{ $card }} min-w-0 lg:col-span-8">
                        <h3 class="{{ $heading }}">Transaction Activity</h3>
                        <p class="{{ $muted }}">Transactions by status over time</p>
                                    @isset($blockchain['activity'])
                                        <x-partials.chart type="activity" stacked unit="transactions"
                                            :empty="$blockchain['total'] === 0"
                                            :labels="$blockchain['activity']['labels']"
                                            :datasets="$blockchain['activity']['datasets']"
                                            aria="Blockchain transaction activity over time" />
                                    @else
                                        <p class="{{ $muted }} mt-3">Not available yet.</p>
                                    @endisset
                    </article>
                </div>
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-700">
                        <h3 class="{{ $heading }}">Recent blockchain transactions</h3>
                    </div>
                    @if (empty($blockchain['recent']))
                        <p class="{{ $muted }} px-5 py-4">No transactions in this period.</p>
                    @else
                        <div class="divide-y divide-slate-200 dark:divide-slate-700">
                            @foreach ($blockchain['recent'] as $transaction)
                                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                                    <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $transaction['reference_number'] }}</span>
                                    <span class="{{ $muted }}">{{ $transaction['status'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- ───────── Staff Performance ───────── --}}
                <h2 class="{{ $heading }} pt-2">Staff Performance</h2>
                <h3 class="{{ $heading }}">Performance Comparison</h3>
                @isset($staff_performance['totals'])
                            @php $totals = $staff_performance['totals']; @endphp
                            <div class="{{ $statBox }} lg:grid-cols-4">
                                <x-admin.stat-card label="Processed" subtitle="Approved or rejected" :value="$totals['processed']" />
                                <x-admin.stat-card label="Pending workload" subtitle="Awaiting action" :value="$totals['pending_workload']" />
                                <x-admin.stat-card label="Overdue" subtitle="Past the deadline" :value="$totals['overdue']" />
                                <x-admin.stat-card label="Avg. processing time" subtitle="Submission to decision"
                                    :value="$totals['average_processing_hours'] === null ? '—' : number_format($totals['average_processing_hours'], 2) . ' hrs'" />
                            </div>
                        @endisset
                <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
                        <article class="{{ $card }} min-w-0 lg:col-span-5">
                            <h3 class="{{ $heading }}">Workload Distribution</h3>
                            <p class="{{ $muted }}">Open requests assigned to each staff member</p>
                            @isset($staff_performance['workload'])
                                <x-partials.chart type="staff-workload" unit="open" uniform
                                    :empty="array_sum($staff_performance['workload']['values']) === 0"
                                    :labels="$staff_performance['workload']['labels']"
                                    :values="$staff_performance['workload']['values']"
                                    aria="Open requests per staff member" />
                            @else
                                <p class="{{ $muted }} mt-3">Not available yet.</p>
                            @endisset
                        </article>
                    <div class="min-w-0 lg:col-span-7">
                        {{-- Click a column heading to sort. --}}
                        <div data-report-sortable class="[&_th]:cursor-pointer [&_th]:select-none [&_th[aria-sort=ascending]]:underline [&_th[aria-sort=descending]]:underline">
                            <x-tables.card :searchable="false" :per-page-options="[]">
                                <x-tables.toolbar key="report-staff-performance"
                                    :total="count($staff_performance['staff'])" total-label="Staff shown"
                                    :search="true" search-placeholder="Search staff..." />

                                <x-tables.table
                                    :heads="['Staff member', 'Processed', 'Approved', 'Rejected', 'Avg. processing time']"
                                    :empty="empty($staff_performance['staff'])"
                                    message="No staff data in this period.">
                                    @foreach ($staff_performance['staff'] as $staff)
                                        <x-tables.row>
                                            <td data-title><x-tables.user-cell :name="$staff['staff_name']" /></td>
                                            <td data-label="Processed">{{ $staff['processed'] }}</td>
                                            <td data-label="Approved">{{ $staff['approved'] }}</td>
                                            <td data-label="Rejected">{{ $staff['rejected'] }}</td>
                                            <td data-label="Avg. processing time">{{ $staff['average_processing_hours'] === null ? '—' : number_format($staff['average_processing_hours'], 2) . ' hrs' }}</td>
                                        </x-tables.row>
                                    @endforeach
                                </x-tables.table>
                            </x-tables.card>
                        </div>
                        @if (($staff_performance['unattributed'] ?? 0) > 0)
                            <p class="{{ $muted }}">Completed decisions without a recorded processor: {{ $staff_performance['unattributed'] }}</p>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection