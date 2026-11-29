<div class="mt-2 space-y-4 py-5 px-3 sm:px-6 rounded-lg bg-white dark:bg-slate-900">
    <div class="grid grid-cols-1 gap-3 lg:grid-cols-3" aria-label="Registered citizen metrics">
        <x-admin.stat-card label="Registered citizens" :value="$citizens['total']"
            subtitle="Citizen accounts in the system" />
        <x-admin.stat-card label="Identity Review Rates"
            :value="$citizens['review_count'] ? number_format($citizens['approval_rate'], 1) . '%' : 'No decisions'"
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
            <x-partials.chart type="registrations" height="h-72" unit="citizens"
                :empty="array_sum($citizens['registration_trend']['values']) === 0"
                :labels="$citizens['registration_trend']['labels']"
                :values="$citizens['registration_trend']['values']"
                aria="Citizen registrations over time" />
        </article>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
        <x-admin.stat-card label="Identity approval rate"
            :value="$citizens['review_count'] ? number_format($citizens['approval_rate'], 1) . '%' : 'No decisions'"
            :subtitle="$citizens['review_count'] ? $citizens['review_period_label'] . ' · ' . $citizens['review_count'] . ' reviewed decisions' : $citizens['review_period_label']" />
    </div>
</div>
