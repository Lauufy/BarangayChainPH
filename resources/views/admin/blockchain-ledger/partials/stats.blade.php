<div class="grid grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900 lg:grid-cols-3 2xl:grid-cols-5">
    <x-admin.stat-card label="Confirmed Transactions" subtitle="Recordings and revocations" :value="number_format($confirmed)"
        :latest="$confirmedLatest" latest-label="Last confirmed" empty-text="No confirmed transactions yet" />
    <x-admin.stat-card label="Submitted Transactions" subtitle="Awaiting on-chain confirmation" :value="number_format($submitted)"
        :latest="$submittedLatest" latest-label="Last update" empty-text="No submitted transactions" />
    <x-admin.stat-card label="Revoked Transactions" subtitle="Permits with a recorded revocation" :value="number_format($revoked)"
        :latest="$revokedLatest" latest-label="Last revoked" empty-text="No revoked permits" />
    <x-admin.stat-card label="Pending / Paused" subtitle="Waiting to be written to the ledger" :value="number_format($waiting)"
        :latest="$waitingLatest" latest-label="Last update" empty-text="Nothing waiting" />
    <x-admin.stat-card label="Failed Transactions" subtitle="Unsuccessful ledger writes" :value="number_format($failed)"
        :latest="$failedLatest" latest-label="Last failure" empty-text="No failed transactions" :invert="true" />
</div>
