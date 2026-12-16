<section aria-label="Payment summary" class="grid grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white lg:grid-cols-4 dark:border-slate-700 dark:bg-slate-900">
    <x-admin.stat-card label="Awaiting Verification" :value="number_format($stats->pending)"
        note="Pending review" empty-text="No pending payments" />
    <x-admin.stat-card label="Payments Received" :value="number_format($stats->received)"
        note="All confirmed payments" empty-text="No confirmed payments" />
    <x-admin.stat-card label="Collected Today" :value="'₱'.number_format($stats->today / 100, 2)"
        note="Since midnight in Manila" />
    <x-admin.stat-card label="Total Collections" :value="'₱'.number_format($stats->collected / 100, 2)"
        note="All time" />
</section>
