<div class="space-y-4 py-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="{{ $heading }}">Blockchain Transactions</h2>
        <a href="{{ route('admin.blockchain-ledger.index') }}" class="{{ $focus }} {{ $ledgerBtn }}">Open ledger</a>
    </div>
    <h3 class="{{ $heading }}">Document Verification</h3>
    <div class="{{ $statBox }} lg:grid-cols-5">
        <x-admin.stat-card label="Documents Issued" subtitle="Issued in the selected period"
            :value="$documents['documents_issued']" />
        <x-admin.stat-card label="Verification attempts" subtitle="Logged submissions in the period"
            :value="$documents['verification_attempts']" />
        <x-admin.stat-card label="Valid rate"
            :subtitle="$documents['verification_attempts'] ? 'Share of attempts that passed' : 'No attempts'"
            :value="$documents['verification_attempts'] ? number_format($documents['valid_rate'], 1) . '%' : '—'" />
        <x-admin.stat-card label="Documents Revoked" subtitle="Revoked in the selected period"
            :value="$documents['documents_revoked']" />
        <x-admin.stat-card label="Never verified" subtitle="Issued, no logged attempt"
            :value="$documents['without_verification']" />
    </div>
    <p class="{{ $muted }}">Blockchain transactions confirm a record was written to the ledger, not that a document passed verification.</p>
    <div class="{{ $statBox }} lg:grid-cols-5">
        <x-admin.stat-card label="Total" subtitle="All transaction statuses" :value="$blockchain['total']" />
        @foreach ([['Successful', $blockchain['successful'], 'bg-emerald-600'], ['Failed', $blockchain['failed'], 'bg-rose-600'], ['Pending', $blockchain['pending'], 'bg-amber-500'], ['Revoked', $blockchain['revoked'], 'bg-slate-500']] as [$stateLabel, $stateCount, $stateColor])
            <x-admin.stat-card :label="$stateLabel" :value="$stateCount" subtitle="Ledger transactions">
                <x-slot:icon><span class="{{ $stateColor }} size-2 rounded-full"></span></x-slot:icon>
            </x-admin.stat-card>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
        <article class="{{ $card }} min-w-0 lg:col-span-4">
            <h3 class="{{ $heading }}">Verification Attempts by Result</h3>
            <x-partials.chart type="documents" center="attempts"
                :empty="($documents['valid'] + $documents['invalid'] + $documents['revoked'] + $documents['other']) === 0"
                :labels="['Valid', 'Invalid', 'Revoked', 'Other']"
                :values="[$documents['valid'], $documents['invalid'], $documents['revoked'], $documents['other']]"
                aria="Verification attempts by result" />
        </article>
        <article class="{{ $card }} min-w-0 lg:col-span-8">
            <h3 class="{{ $heading }}">Transaction Activity</h3>
            <p class="{{ $muted }}">Transactions by status over time</p>
            <x-partials.chart type="activity" stacked unit="transactions"
                :empty="$blockchain['total'] === 0"
                :labels="$blockchain['activity']['labels']"
                :datasets="$blockchain['activity']['datasets']"
                aria="Blockchain transaction activity over time" />
        </article>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
        <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-700">
            <h3 class="{{ $heading }}">Recent blockchain transactions</h3>
        </div>
        @if (empty($blockchain['recent']))
            <p class="{{ $muted }} px-5 py-4">No transactions in this period.</p>
        @else
            <div class="divide-y divide-slate-200 dark:divide-slate-700">
                @foreach ($blockchain['recent'] as $transaction)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                        <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $transaction['reference_number'] }}</span>
                        <span class="{{ $muted }}">{{ $transaction['status'] }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
