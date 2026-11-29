<div class="grid grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white lg:grid-cols-3 dark:border-slate-700 dark:bg-slate-900">
    <x-admin.stat-card label="Documents Submitted" subtitle="All issued documents" :value="number_format($submitted)"
        :latest="$submittedLatest" latest-label="Last issued" />
    <x-admin.stat-card label="Pending Review" subtitle="Awaiting authentication" :value="number_format($pending)" :invert="true"
        :latest="$pendingLatest" latest-label="Oldest waiting" />
    <x-admin.stat-card label="Authenticated" subtitle="Verified and active" :value="number_format($authenticated)"
        :latest="$authenticatedLatest" latest-label="Last authenticated" />
</div>
