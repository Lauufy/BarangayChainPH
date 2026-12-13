@use('Illuminate\Support\Str')
@inject('health', 'App\Services\BlockchainHealthService')

<x-tables.card live-query="blockchain-ledger" :paginator="$records" :searchable="false" :per-page-options="[5, 10, 15, 25]" item-label="records">
    <x-tables.toolbar key="blockchain-ledger" :search-url="route('admin.blockchain-ledger.sections.table')" :total="$total" total-label="All Transactions" :search="true"
        search-placeholder="Search by transaction or permit number" :date-action="route('admin.blockchain-ledger.index')"
        :date-params="array_filter(['blockchain-ledger_status' => $status] + request()->except(['page', 'status']))"
        :filters="[[ 'name' => 'status', 'title' => 'Transaction status', 'allLabel' => 'All statuses', 'options' => $statuses, 'selected' => $status ]]">
    </x-tables.toolbar>
    <x-tables.table :heads="['Permit', 'Issue Transaction', 'Revoke Transaction', 'Document Hash', 'Status', 'Recorded']"
        :empty="$records->isEmpty()" message="No blockchain records yet."
        hint="Records appear here once a permit is written to the blockchain.">
        @foreach ($records as $record)
            <x-tables.row>
                <td data-title>
                    {{ $record->issuedDocument->document_number }}
                    <span class="text-xs font-normal text-slate-500">v{{ $record->issuedDocument->version }}</span>
                </td>
                <td data-label="Issue transaction">
                    @if ($url = $record->transactionUrl($record->tx_hash))
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="font-mono text-xs text-[#17325c] hover:underline dark:text-slate-300">{{ Str::limit($record->tx_hash, 16) }}</a>
                    @else
                        <span class="text-slate-400">—</span>
                    @endif
                </td>
                <td data-label="Revoke transaction" data-detail>
                    @if ($url = $record->transactionUrl($record->revoke_tx_hash))
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="font-mono text-xs text-[#17325c] hover:underline dark:text-slate-300">{{ Str::limit($record->revoke_tx_hash, 16) }}</a>
                    @else
                        <span class="text-slate-400">—</span>
                    @endif
                </td>
                <td data-label="Document hash" data-detail class="font-mono text-xs">{{ Str::limit($record->issuedDocument->file_hash, 16) }}</td>
                <td data-side="right">
                    @if ($record->issuanceState() === 'confirmed' && ! $record->tx_hash)
                        <x-tables.badge status variant="warning">Hash recovery needed</x-tables.badge>
                    @else
                        <x-tables.badge status :variant="match ($record->issuanceState()) {
                            'confirmed' => 'success',
                            'failed' => 'danger',
                            'revoked' => 'neutral',
                            default => 'warning',
                        }">
                            {{ ucfirst($record->issuanceState()) }}
                        </x-tables.badge>
                        @if ($since = $health->stalledSince($record))
                            <span class="block text-xs font-semibold text-amber-800 dark:text-amber-300">
                                {{ $record->revoke_tx_hash ? 'Revocation' : 'Issuance' }} overdue
                            </span>
                            <span class="block text-xs">Submitted {{ $since->timezone('Asia/Manila')->format('M j, Y g:i A') }} Manila</span>
                        @endif
                    @endif
                </td>
                <td data-date data-label="Recorded" class="sm:whitespace-nowrap">
                    {{ $record->recorded_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? 'N/A' }}
                </td>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</x-tables.card>
