<div class="grid grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900 lg:grid-cols-3">
    <x-admin.stat-card label="Pending Reviews" subtitle="Awaiting a decision" :value="$counts['pending'] ?? 0" :latest="$latest['pending'] ?? null"
        latest-label="Last submitted" empty-text="Nothing waiting for review" :invert="true" />
    <x-admin.stat-card label="Verified Citizens" subtitle="Approved identities" :value="$counts['verified'] ?? 0" :latest="$latest['verified'] ?? null"
        latest-label="Last verified" empty-text="No verified citizens yet" />
    <x-admin.stat-card label="Rejected Requests" subtitle="Declined submissions" :value="$counts['rejected'] ?? 0" :latest="$latest['rejected'] ?? null"
        latest-label="Last rejected" empty-text="No rejected requests" :invert="true" />
</div>
