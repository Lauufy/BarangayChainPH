<?php

namespace App\Http\Controllers\Admin;

use App\Exports\BlockchainLedgerExport;
use App\Http\Controllers\Controller;
use App\Models\BlockchainRecord;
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
        return view('admin.blockchain-ledger.index');
    }

    public function sectionStats(): View
    {
        $stats = CacheVersion::remember('admin.blockchain-ledger', 'admin.blockchain-ledger.stats', 60, function (): array {
            $toDate = fn ($value) => $value ? Carbon::parse($value) : null;
            $recorded = BlockchainRecord::whereNotNull('recorded_at')->count();
            $revoked = BlockchainRecord::whereNotNull('revoked_at')->count();
            $failedQuery = fn () => BlockchainRecord::whereRaw(BlockchainRecord::STATE_SQL.' = ?', ['failed']);
            $waitingQuery = fn () => BlockchainRecord::whereRaw(BlockchainRecord::STATE_SQL.' in (?, ?)', ['pending', 'paused']);

            $revokedLatest = $toDate(BlockchainRecord::max('revoked_at'));
            $confirmedLatest = collect([
                $toDate(BlockchainRecord::max('recorded_at')),
                $revokedLatest,
            ])->filter()->max();

            return [
                'confirmed' => $recorded + $revoked,
                'revoked' => $revoked,
                'failed' => $failedQuery()->count(),
                'waiting' => $waitingQuery()->count(),
                'confirmedLatest' => $confirmedLatest,
                'revokedLatest' => $revokedLatest,
                'failedLatest' => $toDate($failedQuery()->max('updated_at')),
                'waitingLatest' => $toDate($waitingQuery()->max('updated_at')),
            ];
        });

        return view('admin.blockchain-ledger.partials.stats', $stats);
    }

    public function sectionTable(Request $request, BlockchainLedgerExport $export): View
    {
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        // Ignore unknown status values
        $status = $request->query('status');
        $status = is_string($status) && array_key_exists($status, self::STATUSES) ? $status : null;

        $records = $export->query($request)
            ->when($status, fn ($query) => $query->whereRaw(BlockchainRecord::STATE_SQL.' = ?', [$status]))
            ->paginate($perPage)
            ->appends($request->except('search'));

        $confirmed = BlockchainRecord::whereNotNull('recorded_at')->count();
        $revoked = BlockchainRecord::whereNotNull('revoked_at')->count();
        $failed = BlockchainRecord::whereRaw(BlockchainRecord::STATE_SQL.' = ?', ['failed'])->count();

        return view('admin.blockchain-ledger.partials.table', [
            'records' => $records,
            'statuses' => self::STATUSES,
            'status' => $status,
            'total' => $confirmed + $revoked + $failed,
        ]);
    }
}
