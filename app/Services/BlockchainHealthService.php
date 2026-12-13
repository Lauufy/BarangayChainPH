<?php

namespace App\Services;

use App\Models\BlockchainRecord;
use App\Models\ContractDeployment;
use App\Models\User;
use App\Notifications\BlockchainHealthAlert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class BlockchainHealthService
{
    private const STATES = ['pending', 'submitted', 'failed', 'paused'];

    public function heartbeat(string $process): void
    {
        try {
            Cache::put("blockchain.heartbeat.$process", now()->timestamp, now()->addDays(7));
        } catch (Throwable $error) {
            // Monitoring must not prevent the worker or scheduled tasks from running.
            report($error);
        }
    }

    public function processes(): array
    {
        $signals = [];
        foreach (['worker' => 'Queue worker', 'scheduler' => 'Scheduler'] as $key => $label) {
            $time = Cache::get("blockchain.heartbeat.$key");
            $last = is_int($time) && $time <= now()->timestamp ? Carbon::createFromTimestamp($time, 'Asia/Manila') : null;
            $signals[$key] = [
                'label' => $label,
                'last' => $last,
                'status' => match (true) {
                    ! $last => 'Unknown',
                    $last->lte(now()->subMinutes(config('blockchain.heartbeat_minutes'))) => 'Overdue',
                    default => 'Recent',
                },
            ];
        }

        return $signals;
    }

    public function registryRecords(ContractDeployment $active): Builder
    {
        return BlockchainRecord::whereIn('network', $active->active_network === 'sepolia' ? ['live', 'sepolia'] : [$active->active_network])
            ->where(fn ($q) => $q->whereRaw('lower(contract) = ?', [strtolower($active->contract_address)])->orWhereNull('contract'));
    }

    public function stalledSince(BlockchainRecord $record): ?Carbon
    {
        if ($record->issuanceState() !== 'submitted') {
            return null;
        }

        $at = filled($record->revoke_tx_hash) ? $record->revoke_submitted_at : $record->submitted_at;

        return $at?->lt(now()->startOfSecond()->subMinutes(config('blockchain.stalled_minutes'))) ? $at : null;
    }

    public function records(?ContractDeployment $active): array
    {
        $query = $active ? $this->registryRecords($active) : BlockchainRecord::query();
        $groups = $query->selectRaw(BlockchainRecord::STATE_SQL.' as state, count(*) as total')
            ->selectRaw('max(recorded_at) as issued, max(revoked_at) as revoked')
            ->selectRaw('sum(case when (case when revoke_tx_hash is not null then revoke_submitted_at else submitted_at end) < ? then 1 else 0 end) as delayed',
                [now()->startOfSecond()->subMinutes(config('blockchain.stalled_minutes'))])
            ->groupBy('state')->get()->keyBy('state');
        $last = max($groups->max('issued'), $groups->max('revoked'));

        return [
            'attention' => collect(self::STATES)->mapWithKeys(fn ($state) => [$state => (int) ($groups->get($state)?->total ?? 0)])->all(),
            'stalled' => (int) ($groups->get('submitted')?->delayed ?? 0),
            'last' => $last ? Carbon::parse($last)->timezone('Asia/Manila') : null,
        ];
    }

    public function checkProcessing(): void
    {
        $worker = $this->processes()['worker']['status'];
        $conditions = [];
        if ($worker !== 'Unknown') {
            $conditions['worker'] = ['worker', $worker === 'Overdue'];
        }
        if ($active = ContractDeployment::active()) {
            $records = $this->records($active);
            $conditions['failed'] = [$active->getKey(), $records['attention']['failed'] > 0];
            $conditions['stalled'] = [$active->getKey(), $records['stalled'] > 0];
        }

        $this->notifyChanges($conditions);
    }

    public function checkRegistry(ContractDeployment $active, array $info): void
    {
        $conditions = [];
        if (is_bool($info['paused'] ?? null)) {
            $conditions['paused'] = [$active->getKey(), $info['paused']];
        }
        $balance = $this->balanceStatus($info);
        if (in_array($balance, ['low', 'sufficient'], true) && filled($info['issuer'] ?? null)) {
            $conditions['balance'] = [$active->getKey().':'.strtolower($info['issuer']), $balance === 'low'];
        }

        try {
            $this->notifyChanges($conditions);
        } catch (Throwable $error) {
            // Keep verified contract information available during an inbox outage.
            report($error);
        }
    }

    private function notifyChanges(array $conditions): void
    {
        if (! $conditions) {
            return;
        }

        // Serialize transitions per recipient, including concurrent status refreshes.
        $ids = User::whereIn('role', ['admin', 'staff'])->where('status', 'active')->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $conditions) {
                $user = User::where('status', 'active')->lockForUpdate()->find($id);
                if (! $user?->hasPermission('contracts.view')) {
                    return;
                }
                // Multiple transitions can share a second. Read state is independent.
                $history = $user->notifications()->where('type', BlockchainHealthAlert::class)
                    ->get(['data'])->pluck('data')->sortBy('sequence')->keyBy('scope');
                foreach ($conditions as $condition => [$identity, $open]) {
                    $scope = hash('sha256', $condition.':'.$identity);
                    $last = $history->get($scope);
                    if (($last['open'] ?? false) !== $open) {
                        $user->notify(new BlockchainHealthAlert($condition, $scope, $open, ($last['sequence'] ?? 0) + 1));
                    }
                }
            });
        }
    }

    private function balanceStatus(array $info): string
    {
        $balance = (string) ($info['balance'] ?? '');
        $reserve = config('blockchain.low_balance_eth');
        $decimal = '/^\d+(?:\.\d{1,18})?$/D';

        return match (true) {
            ! preg_match($decimal, $balance) => 'unavailable',
            ! preg_match($decimal, $reserve) => 'invalid_threshold',
            bccomp($balance, $reserve, 18) < 0 || bccomp($balance, '0', 18) === 0 => 'low',
            default => 'sufficient',
        };
    }

    public function warnings(?array $info, array $signals): array
    {
        $warnings = [];
        foreach ($signals as $signal) {
            if ($signal['status'] === 'Overdue') {
                $warnings[] = $signal['label'].' heartbeat overdue. Ask the operator to check the service.';
            }
        }
        if ($info === null) {
            return $warnings;
        }
        if (($info['issuerAuthorized'] ?? null) === false) {
            $warnings[] = 'The issuer is not authorized to record permits.';
        }
        if (($info['paused'] ?? false) === true) {
            $warnings[] = 'The registry is paused. New permits are on hold.';
        }
        $warning = match ($this->balanceStatus($info)) {
            'unavailable' => 'Issuer balance unavailable.',
            'invalid_threshold' => 'Check the issuer balance warning threshold.',
            'low' => 'Low issuer balance. Check funding before submitting transactions (reserve '.config('blockchain.low_balance_eth').' ETH).',
            default => null,
        };
        if ($warning) {
            $warnings[] = $warning;
        }

        return $warnings;
    }
}
