<div class="grid grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900 lg:grid-cols-3">
    <x-admin.stat-card label="Total Requests" subtitle="All submitted applications" :value="number_format($counts['total'] ?? 0)"
        :latest="$latest['total'] ?? null" latest-label="Last submitted">
        <x-slot:icon>
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 7h-3a2 2 0 0 1-2-2V2" />
                <path d="M9 18a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h7l4 4v10a2 2 0 0 1-2 2Z" />
                <path d="M3 7.6v12.8A1.6 1.6 0 0 0 4.6 22h9.8" />
            </svg>
        </x-slot:icon>
    </x-admin.stat-card>

    <x-admin.stat-card label="Pending / Processing" subtitle="Awaiting review or currently handled"
        :value="number_format($counts['pending'] ?? 0)" :invert="true" :latest="$latest['processing'] ?? null" latest-label="Last updated">
        <x-slot:icon>
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10" />
                <polyline points="12 6 12 12 16 14" />
            </svg>
        </x-slot:icon>
    </x-admin.stat-card>

    <x-admin.stat-card label="Completed" subtitle="Approved or released" :value="number_format($counts['completed'] ?? 0)"
        :latest="$latest['completed'] ?? null" latest-label="Last completed">
        <x-slot:icon>
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10" />
                <path d="m9 12 2 2 4-4" />
            </svg>
        </x-slot:icon>
    </x-admin.stat-card>
</div>
