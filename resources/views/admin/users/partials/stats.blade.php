<div class="grid grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
    <x-admin.stat-card label="Total Accounts" subtitle="All registered system accounts" :value="$counts['total']"
        :latest="$latest['total'] ?? null" latest-label="Last created" empty-text="No accounts yet" />
    <x-admin.stat-card label="Employee Accounts" subtitle="Barangay personnel and staff" :value="$counts['staff']"
        :latest="$latest['staff'] ?? null" latest-label="Last created" empty-text="No employee accounts yet" />
</div>
