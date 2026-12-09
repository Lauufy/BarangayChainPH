<div class="grid grid-cols-1 divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white *:before:hidden sm:grid-cols-3 sm:divide-x sm:divide-y-0 dark:divide-slate-700 dark:border-slate-700 dark:bg-slate-900">
    <x-admin.stat-card label="Total Citizen" subtitle="With or without an online account" :value="$counts['citizen']"
        :latest="$latest['citizen'] ?? null" latest-label="Last created" empty-text="No citizens yet" />
    <x-admin.stat-card label="Registered Accounts" subtitle="All registered system accounts" :value="$counts['total']"
        :latest="$latest['total'] ?? null" latest-label="Last created" empty-text="No accounts yet" />
    <x-admin.stat-card label="Employee" subtitle="Barangay personnel and staff" :value="$counts['staff']"
        :latest="$latest['staff'] ?? null" latest-label="Last created" empty-text="No employee accounts yet" />
</div>
