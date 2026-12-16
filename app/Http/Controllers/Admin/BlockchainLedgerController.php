<?php

namespace App\Http\Controllers\Admin;

use App\Exports\BlockchainLedgerExport;
use App\Http\Controllers\Controller;
use App\Models\BlockchainRecord;
use App\Support\AdminTableQuery;
use App\Support\CacheVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Shows what has been recorded on the blockchain. */
class BlockchainLedgerController extends Controller
{
    /** Filterable transaction states. */
    private const STATUSES = [
        'confirmed' => 'Confirmed',
        'failed' => 'Failed',
        'revoked' => 'Revoked',
        'pending' => 'Pending',
        'submitted' => 'Submitted',
        'paused' => 'Paused',
    ];

    public function index(Request $request, BlockchainLedgerExport $export): View
    {
        if (! AdminTableQuery::fullPage($request)) {
            AdminTableQuery::filters($request);

            return view('admin.blockchain-ledger.index', ['fullPage' => false]);
        }

        return view('admin.blockchain-ledger.index', [
            'fullPage' => true,
            'statsData' => $this->statsData(),
            'tableData' => $this->tableData($request, $export),
        ]);
    }

    public function sectionStats(): View
    {
        return view('admin.blockchain-ledger.partials.stats', $this->statsData());
    }

    private function statsData(): array
    {
        return CacheVersion::remember('admin.blockchain-ledger', 'admin.blockchain-ledger.stats.v2', 60, function (): array {
            $toDate = fn ($value) => $value ? Carbon::parse($value) : null;
            $state = BlockchainRecord::STATE_SQL;
            $aggregate = BlockchainRecord::query()
                ->selectRaw('count(case when recorded_at is not null then 1 end) as recorded_count')
                ->selectRaw('count(case when revoked_at is not null then 1 end) as revoked_count')
                ->selectRaw("count(case when {$state} = ? then 1 end) as submitted_count", ['submitted'])
                ->selectRaw("count(case when {$state} = ? then 1 end) as failed_count", ['failed'])
                ->selectRaw("count(case when {$state} in (?, ?) then 1 end) as waiting_count", ['pending', 'paused'])
                ->selectRaw('max(recorded_at) as recorded_latest')
                ->selectRaw('max(revoked_at) as revoked_latest')
                ->selectRaw("max(case when {$state} = ? then updated_at end) as submitted_latest", ['submitted'])
                ->selectRaw("max(case when {$state} = ? then updated_at end) as failed_latest", ['failed'])
                ->selectRaw("max(case when {$state} in (?, ?) then updated_at end) as waiting_latest", ['pending', 'paused'])
                ->first();

            $revokedLatest = $toDate($aggregate->revoked_latest);
            $confirmedLatest = collect([
                $toDate($aggregate->recorded_latest),
                $revokedLatest,
            ])->filter()->max();

            return [
                'confirmed' => (int) $aggregate->recorded_count + (int) $aggregate->revoked_count,
                'revoked' => (int) $aggregate->revoked_count,
                'submitted' => (int) $aggregate->submitted_count,
                'failed' => (int) $aggregate->failed_count,
                'waiting' => (int) $aggregate->waiting_count,
                'confirmedLatest' => $confirmedLatest?->toIso8601String(),
                'revokedLatest' => $revokedLatest?->toIso8601String(),
                'submittedLatest' => $toDate($aggregate->submitted_latest)?->toIso8601String(),
                'failedLatest' => $toDate($aggregate->failed_latest)?->toIso8601String(),
                'waitingLatest' => $toDate($aggregate->waiting_latest)?->toIso8601String(),
            ];
        });
    }

    public function sectionTable(Request $request, BlockchainLedgerExport $export): View
    {
        return view('admin.blockchain-ledger.partials.table', $this->tableData($request, $export));
    }

    private function tableData(Request $request, BlockchainLedgerExport $export): array
    {
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        // Ignore unknown status values
        $status = $request->query('blockchain-ledger_status', $request->query('status'));
        $status = is_string($status) && array_key_exists($status, self::STATUSES) ? $status : null;

        $filters = AdminTableQuery::filters($request);
        $search = AdminTableQuery::search($request);
        $query = $export->query($request)
            ->when($status, fn ($query) => $query->whereRaw(BlockchainRecord::STATE_SQL.' = ?', [$status]))
            ->when($search !== '', fn ($query) => $query->where(function ($match) use ($search): void {
                AdminTableQuery::matches($match, $search, ['tx_hash', 'revoke_tx_hash']);
                $match->orWhereHas('issuedDocument', fn ($document) => AdminTableQuery::matches($document, $search, ['document_number', 'file_hash']));
            }));
        AdminTableQuery::dates($query, $filters, 'recorded_at');
        $records = AdminTableQuery::order($query, $filters, 'recorded_at')->paginate($perPage)
            ->setPath(route('admin.blockchain-ledger.index'))->withQueryString();

        return [
            'records' => $records,
            'statuses' => self::STATUSES,
            'status' => $status,
            'total' => BlockchainRecord::count(),
        ];
    }
}
