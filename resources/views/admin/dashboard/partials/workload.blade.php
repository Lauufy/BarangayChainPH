@if ($workload)
    @php
        $oldestItem = $workload['oldest_item'] ?? null;
        $oldestDays = $oldestItem['age_days'] ?? null;
    @endphp

    <section class="rounded-2xl border border-slate-200 bg-white p-3 shadow-sm dark:border-white/10 dark:bg-slate-800 sm:p-5" aria-labelledby="staff-workload-heading">
        <h2 id="staff-workload-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">My workload</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
            @if ($workload['can_review_permits'] || $workload['can_review_identity'])
                Open items in the queues you can review.
            @else
                No review queues are assigned to your account.
            @endif
        </p>

        <div class="mt-4 grid grid-cols-1 min-[420px]:grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900 lg:grid-cols-3">
            @if ($workload['can_review_permits'])
                <x-admin.stat-card label="Requests awaiting action" subtitle="Open service requests" :value="$workload['requests']" />
            @endif
            @if ($workload['can_review_identity'])
                <x-admin.stat-card label="Identity reviews in queue" subtitle="Submissions awaiting review" :value="$workload['identity_reviews']" />
            @endif
            <x-admin.stat-card label="Oldest pending item" :value="$oldestItem['label'] ?? 'No open items.'"
                :subtitle="$oldestDays === null ? null : $oldestDays . ($oldestDays === 1 ? ' day old' : ' days old')" />
        </div>
    </section>
@endif
