<section class="mt-2 space-y-4 py-5 px-3 sm:px-6 rounded-lg bg-white dark:bg-slate-900" data-report-staff-panel>
    <h3 class="{{ $heading }}">Performance Comparison</h3>
    @php $totals = $staff_performance['totals']; @endphp
    <div class="{{ $statBox }} lg:grid-cols-4">
        <x-admin.stat-card label="Processed" subtitle="Approved or rejected" :value="$totals['processed']" />
        <x-admin.stat-card label="Pending workload" subtitle="Awaiting action" :value="$totals['pending_workload']" />
        <x-admin.stat-card label="Overdue" subtitle="Past the deadline" :value="$totals['overdue']" />
        <x-admin.stat-card label="Avg. processing time" subtitle="Submission to decision"
            :value="$totals['average_processing_hours'] === null ? '—' : number_format($totals['average_processing_hours'], 2) . ' hrs'" />
    </div>

    <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
        <article class="{{ $card }} min-w-0 lg:col-span-5">
            <h3 class="{{ $heading }}">Workload Distribution</h3>
            <p class="{{ $muted }}">Open requests assigned to each staff member</p>
            <x-partials.chart type="staff-workload" unit="open" uniform
                :empty="array_sum($staff_performance['workload']['values']) === 0"
                :labels="$staff_performance['workload']['labels']"
                :values="$staff_performance['workload']['values']"
                aria="Open requests per staff member" />
        </article>
        <div class="min-w-0 lg:col-span-7">
            <div data-report-sortable
                class="[&_th]:cursor-pointer [&_th]:select-none [&_th[aria-sort=ascending]]:underline [&_th[aria-sort=descending]]:underline">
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
</section>
