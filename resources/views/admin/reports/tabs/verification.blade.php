<div class="min-w-0 space-y-5">
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">
        <article class="{{ $card }} min-w-0 xl:col-span-8">
            <h2 class="{{ $heading }}">Transaction Activity</h2>
            <p class="{{ $muted }}">Blockchain transactions by status over time</p>
            <x-partials.chart type="activity" stacked unit="transactions" height="h-64 sm:h-72"
                :empty="$blockchain['total'] === 0" :labels="$blockchain['activity']['labels']"
                :datasets="$blockchain['activity']['datasets']" aria="Ledger transaction activity over time" />
        </article>
        <article class="{{ $card }} min-w-0 xl:col-span-4">
            <h2 class="{{ $heading }}">Verification Attempts by Result</h2>
            <p class="{{ $muted }}">Document checks logged in the selected period</p>
            <x-partials.chart type="documents" center="attempts" height="h-64 sm:h-72" :empty="$documents['verification_attempts'] === 0"
                :labels="['Valid', 'Invalid', 'Revoked', 'Other']"
                :values="[$documents['valid'], $documents['invalid'], $documents['revoked'], $documents['other']]"
                aria="Verification attempts by result" />
        </article>
    </div>

    <x-tables.card title="Blockchain Transactions" :description="'Showing ' . count($blockchain['recent']) . ' of ' . number_format($blockchain['table_total']) . ' matching transactions.'"
        :searchable="false" :per-page-options="[]" class="w-full min-w-0">
        <x-slot:toolbar>
            @php
                $transactionParams = ['tab' => 'verification'] + request()->only(['from', 'to', 'permit_type', 'document_type', 'grouping', 'full', 'transactions_from', 'transactions_to', 'sort']);
            @endphp
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.blockchain-ledger.index') }}" class="{{ $focus }} rounded-md px-2 py-2 text-sm font-semibold text-blue-700 underline underline-offset-4 dark:text-blue-300">Open ledger</a>
            </div>
        </x-slot:toolbar>
        <x-tables.table :heads="['Reference', 'Document type', 'Status', 'Transaction hash', 'Date (PHT)']"
            :empty="$blockchain['recent'] === []" message="No transactions in this period.">
            @foreach ($blockchain['recent'] as $transaction)
                <x-tables.row>
                    <td data-title>{{ $transaction['reference_number'] }}</td>
                    <td data-label="Document type">{{ $transaction['document_type'] }}</td>
                    <td data-label="Status">
                        <x-tables.badge status :variant="match ($transaction['status']) {
                            'Successful' => 'success', 'Failed' => 'danger', 'Pending' => 'warning', default => 'neutral',
                        }">{{ $transaction['status'] }}</x-tables.badge>
                    </td>
                    <td data-label="Transaction hash">
                        @if ($transaction['explorer_url'])
                            <a href="{{ $transaction['explorer_url'] }}" target="_blank" rel="noopener noreferrer" class="{{ $focus }} text-blue-700 underline dark:text-blue-300">{{ $transaction['transaction_hash'] }}</a>
                        @else
                            {{ $transaction['transaction_hash'] ?? '—' }}
                        @endif
                    </td>
                    <td data-label="Date (PHT)" class="tabular-nums">{{ $transaction['date']?->copy()->setTimezone('Asia/Manila')->format('M j, Y g:i A') ?? '—' }}</td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </x-tables.card>

    <article class="{{ $card }} min-w-0">
        <h2 class="{{ $heading }}">Latest Document Check by Request</h2>
        <p class="{{ $muted }}">Latest logged result for each issued request</p>
        <x-partials.chart type="verification-status" unit="requests" height="h-52"
            :empty="array_sum($documents['latest_results']) === 0"
            :labels="array_map(\Illuminate\Support\Str::headline(...), array_keys($documents['latest_results']))"
            :values="array_values($documents['latest_results'])" aria="Most recent verification result by issued request" />
    </article>

    <x-tables.card title="Document Verification" :searchable="false" :per-page-options="[]" class="w-full min-w-0">
        <x-tables.table :heads="['Metric', 'Value']">
            @foreach (['Documents issued' => $documents['documents_issued'], 'Verification attempts' => $documents['verification_attempts'], 'Valid rate' => $documents['verification_attempts'] ? number_format($documents['valid_rate'], 1) . '%' : 'No attempts', 'Documents revoked' => $documents['documents_revoked'], 'Never verified' => $documents['without_verification']] as $metric => $value)
                <x-tables.row>
                    <td data-title>{{ $metric }}</td>
                    <td data-label="Value" class="tabular-nums">{{ is_int($value) ? number_format($value) : $value }}</td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </x-tables.card>
</div>
