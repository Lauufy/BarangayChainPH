<div class="mt-2 space-y-4 rounded-lg bg-white px-3 py-5 sm:px-6 dark:bg-slate-900">
    <h3 class="{{ $heading }}">Document Verification</h3>
    <div class="{{ $statBox }} lg:grid-cols-5">
        <x-admin.stat-card label="Documents Issued" subtitle="Issued in the selected period" :value="$documents['documents_issued']" />
        <x-admin.stat-card label="Verification attempts" subtitle="Logged submissions in the period" :value="$documents['verification_attempts']" />
        <x-admin.stat-card label="Valid rate" :subtitle="$documents['verification_attempts'] ? 'Share of attempts that passed' : 'No attempts'" :value="$documents['verification_attempts'] ? number_format($documents['valid_rate'], 1) . '%' : '—'" />
        <x-admin.stat-card label="Documents Revoked" subtitle="Revoked in the selected period" :value="$documents['documents_revoked']" />
        <x-admin.stat-card label="Never verified" subtitle="Issued, no logged attempt" :value="$documents['without_verification']" />
    </div>
    <div class="flex justify-between">
        <h3 class="{{ $heading }}">Blockchain Transactions</h3>
        <a href="{{ route('admin.blockchain-ledger.index') }}"
            class="{{ $focus }} text-sm px-4 py-2 rounded-sm font-semibold bg-(--blue-860) text-white hover:bg-blue-900 dark:bg-(--celadon-500)/70 dark:text-(--blue-850) dark:hover:bg-blue-700">Open ledger</a>
    </div>
    @if ($blockchain['total'] === 0)
        <p class="{{ $muted }}">No transactions in this period.</p>
    @endif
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
            <x-partials.chart type="documents" center="attempts" :empty="$documents['valid'] + $documents['invalid'] + $documents['revoked'] + $documents['other'] === 0" :labels="['Valid', 'Invalid', 'Revoked', 'Other']" :values="[$documents['valid'], $documents['invalid'], $documents['revoked'], $documents['other']]"
                aria="Verification attempts by result" />
        </article>
        <article class="{{ $card }} min-w-0 lg:col-span-8">
            <h3 class="{{ $heading }}">Transaction Activity</h3>
            <p class="{{ $muted }}">Transactions by status over time</p>
            <x-partials.chart type="activity" stacked unit="transactions" :empty="$blockchain['total'] === 0" :labels="$blockchain['activity']['labels']"
                :datasets="$blockchain['activity']['datasets']" aria="Blockchain transaction activity over time" />
        </article>
    </div>
</div>
