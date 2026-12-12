<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RecordPermitOnBlockchain;
use App\Jobs\RevokePermitOnBlockchain;
use App\Models\BlockchainRecord;
use App\Models\ContractDeployment;
use App\Services\AuditLogger;
use App\Services\BlockchainRegistry;
use App\Support\AdminTableQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class SmartContractController extends Controller
{
    /** States an operator can act on with the recovery controls. */
    private const ATTENTION_STATES = ['pending', 'submitted', 'failed', 'paused'];

    public function index(Request $request, BlockchainRegistry $registry): View
    {
        $fullPage = AdminTableQuery::fullPage($request);
        if (! $fullPage) {
            AdminTableQuery::filters($request);
        }

        return view('admin.smart-contracts.index', $fullPage
            ? $this->contentData($request, $registry) + ['fullPage' => true]
            : ['fullPage' => false]);
    }

    public function sectionContent(Request $request, BlockchainRegistry $registry): View
    {
        return view('admin.smart-contracts.partials.content', $this->contentData($request, $registry));
    }

    /**
     * @return array{
     *     info: ?array,
     *     active: ?ContractDeployment,
     *     problem: ?string,
     *     attention: array<string, int>,
     *     deployments: LengthAwarePaginator,
     *     network: string,
     *     isAdmin: bool
     * }
     */
    private function contentData(Request $request, BlockchainRegistry $registry): array
    {
        $filters = AdminTableQuery::filters($request);
        if ($request->boolean('refresh')) {
            Cache::forget('blockchain.info');
        }

        $active = ContractDeployment::active();
        $info = $registry->contractInfo();
        $problem = $this->configurationError($active, $info);

        $counts = BlockchainRecord::query()
            ->selectRaw(BlockchainRecord::STATE_SQL.' as state, count(*) as total')
            ->groupBy('state')
            ->pluck('total', 'state');
        $attention = collect(self::ATTENTION_STATES)
            ->mapWithKeys(fn ($state) => [$state => (int) ($counts[$state] ?? 0)])
            ->all();

        $deployments = ContractDeployment::query();
        AdminTableQuery::dates($deployments, $filters, 'deployed_at');

        return [
            'info' => $info,
            'active' => $active,
            'problem' => $problem,
            'attention' => $attention,
            'deployments' => AdminTableQuery::order($deployments, $filters, 'deployed_at')
                ->paginate(8, ['*'], 'deployments')
                ->setPath(route('admin.smart-contracts.index'))
                ->withQueryString(),
            'network' => ContractDeployment::network(),
            'isAdmin' => $request->user()->role === 'admin',
        ];
    }

    public function togglePause(Request $request, BlockchainRegistry $registry): RedirectResponse
    {
        $request->validate(['paused' => 'required|boolean']);

        return $this->operate($registry, $request->boolean('paused') ? 'pause' : 'resume');
    }

    public function recover(string $operation, BlockchainRegistry $registry): RedirectResponse
    {
        return $this->operate($registry, $operation);
    }

    private function configurationError(?ContractDeployment $active, ?array $info): ?string
    {
        return match (true) {
            ! $info => 'Blockchain status unavailable. Check the RPC connection and registry configuration.',
            empty($info['chainMatches']), ($info['chainId'] ?? null) !== config('blockchain.chain_id') => 'Connected to the wrong chain.',
            ! preg_match('/^0x[0-9a-f]{40}$/iD', config('blockchain.contract') ?? '') => 'Registry address missing or invalid.',
            empty($info['hasCode']) => 'No contract bytecode at the configured address.',
            ! $active => 'The configured deployment requires maintainer synchronization.',
            strcasecmp($active->contract_address, $info['contract'] ?? '') !== 0,
            strcasecmp($active->contract_address, config('blockchain.contract') ?? '') !== 0 => 'The configured address differs from the synchronized deployment.',
            empty($info['compatible']), empty($info['supportsPause']) => 'The registry interface could not be verified.',
            strcasecmp($active->owner_address, $info['owner'] ?? '') !== 0 => 'Registry ownership differs from the synchronized owner.',
            default => null,
        };
    }

    private function operate(BlockchainRegistry $registry, string $action): RedirectResponse
    {
        $network = ContractDeployment::network();
        $audit = app(AuditLogger::class);
        $active = null;
        $context = ['network' => $network, 'contract' => config('blockchain.contract'), 'operation' => $action];
        $lock = Cache::lock('registry-management:'.$network, 300);
        $acquired = $lock->get();
        $previousExecutionTimeLimit = (int) ini_get('max_execution_time');
        set_time_limit(180);

        try {
            if (! $acquired) {
                throw new \DomainException('Another registry operation is in progress.');
            }
            $active = ContractDeployment::active();
            Cache::forget('blockchain.info');
            $info = $registry->contractInfo();
            if ($error = $this->configurationError($active, $info)) {
                throw new \DomainException($error);
            }
            if ($action !== 'recover' && empty($info['issuer'])) {
                throw new \DomainException('Issuer wallet missing or invalid. Check the signer configuration.');
            }
            if ($action !== 'recover' && $network === 'mainnet' && ! config('blockchain.mainnet_writes_enabled')) {
                throw new \DomainException('Ethereum mainnet writes are disabled.');
            }
            if (in_array($action, ['pause', 'resume'], true)) {
                $paused = $action === 'pause';
                if (empty($info['isOwner']) || ! is_bool($info['paused'] ?? null) || ($info['paused'] === $paused && ($active->pending_control['paused'] ?? null) !== $paused)) {
                    throw new \DomainException('Owner authorization and a change in recording state are required.');
                }
                $result = $registry->setPaused($paused);
                if (preg_match('/^0x[0-9a-f]{64}$/iD', $result['txHash'] ?? '')) {
                    $context['transaction'] = $result['txHash'];
                }
                if (empty($result['ok']) || ($result['paused'] ?? null) !== $paused
                    || ! preg_match('/^0x[0-9a-f]{64}$/iD', $result['txHash'] ?? '')
                    || ($result['chainId'] ?? null) !== $info['chainId']
                    || strcasecmp($result['contract'] ?? '', $active->contract_address)) {
                    throw new \DomainException('No matching confirmation was received. Refresh status before trying again.');
                }
                $audit->log($paused ? 'contract_paused' : 'contract_resumed', $active, newValues: $context + ['result' => 'confirmed']);
                if (! $paused) {
                    $this->queueRecords($active, 'resume');
                }

                $active->refresh()->forceFill(['pending_control' => null])->saveQuietly();

                return back()->with('success', $paused ? 'Blockchain recording paused.' : 'Blockchain recording resumed. Eligible paused permits were queued.');
            }
            if ($action === 'retry' && empty($info['issuerAuthorized']) && empty($info['isOwner'])) {
                throw new \DomainException('Retry requires an authorized signer.');
            }
            $revocationsOnly = $action === 'retry' && (($info['paused'] ?? null) !== false || empty($info['issuerAuthorized']));
            $count = $this->queueRecords($active, $action, $revocationsOnly);
            $audit->log('contract_'.$action, $active, newValues: $context + ['result' => $count ? 'requested' : 'no_eligible_records', 'count' => $count]);

            $permits = Str::plural('permit', $count);
            $message = match (true) {
                $count === 0 => 'No eligible transactions on the active registry.',
                $action === 'recover' => "Requested confirmation checks for {$count} {$permits}. Refresh the Blockchain Ledger to see the results.",
                default => "Requested retry for {$count} {$permits}. Refresh the Blockchain Ledger to see the results.",
            };

            return back()->with('registry_notice', $message);
        } catch (Throwable $e) {
            $message = $e instanceof \DomainException ? $e->getMessage() : 'The operation could not be completed. Refresh the registry status.';
            $audit->log('contract_operation_failed', $active, newValues: $context + ['result' => $message]);

            return back()->with('error', $message);
        } finally {
            try {
                if ($acquired) {
                    $lock->release();
                    Cache::forget('blockchain.info');
                }
            } finally {
                set_time_limit($previousExecutionTimeLimit);
            }
        }
    }

    private function queueRecords(ContractDeployment $active, string $action, bool $revocationsOnly = false): int
    {
        $states = match ($action) {
            'retry' => ['failed', 'paused', 'pending'], 'resume' => ['paused'], default => ['pending', 'submitted'],
        };
        $reconcileOnly = $action === 'recover';
        $count = 0;
        BlockchainRecord::whereIn('network', $active->active_network === 'sepolia' ? ['live', 'sepolia'] : [$active->active_network])
            ->where(fn ($q) => $q->whereRaw('lower(contract) = ?', [strtolower($active->contract_address)])->orWhereNull('contract'))
            ->where(function ($query) use ($states, $action, $reconcileOnly) {
                $query->whereRaw(BlockchainRecord::STATE_SQL.' in ('.implode(',', array_fill(0, count($states), '?')).')', $states);
                if ($action === 'retry') {
                    $query->orWhere(fn ($submitted) => $submitted->whereRaw(BlockchainRecord::STATE_SQL." = 'submitted'")
                        ->where(fn ($attempt) => $attempt->whereNotNull('error')->orWhereNotNull('signed_transaction')->orWhereNotNull('signed_revocation')));
                }
                if ($reconcileOnly) {
                    $query->orWhere(fn ($confirmed) => $confirmed->whereRaw(BlockchainRecord::STATE_SQL." = 'confirmed'")
                        ->where(fn ($missingProof) => $missingProof->whereNull('tx_hash')
                            ->orWhere('tx_hash', '')
                            ->orWhereHas('issuedDocument', fn ($document) => $document->whereNotNull('revoked_at'))));
                }
            })
            ->when($revocationsOnly, fn ($q) => $q->whereHas('issuedDocument', fn ($docs) => $docs->whereNotNull('revoked_at')))
            ->with('issuedDocument')
            ->whereHas('issuedDocument', fn ($docs) => $docs->whereNull('revoked_at')
                ->orWhere(fn ($q) => $q->whereNotNull('revoked_at')->whereHas('blockchainRecord', fn ($record) => $record->whereNotNull('recorded_at'))))
            ->chunkById(100, function ($records) use (&$count, $reconcileOnly) {
                foreach ($records as $record) {
                    if ($record->issuedDocument->revoked_at) {
                        RevokePermitOnBlockchain::dispatch($record->issued_document_id, $reconcileOnly);
                    } else {
                        RecordPermitOnBlockchain::dispatch($record->issued_document_id, $reconcileOnly);
                    }
                    $count++;
                }
            });

        return $count;
    }
}
