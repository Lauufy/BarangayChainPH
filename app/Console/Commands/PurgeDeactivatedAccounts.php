<?php

namespace App\Console\Commands;

use App\Models\IdentityVerification;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DataErasureService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Throwable;

#[Signature('accounts:purge-deactivated {--force : Permanently delete eligible accounts}')]
#[Description('Purge citizen and staff accounts that have been self-deactivated for 30 days')]
class PurgeDeactivatedAccounts extends Command
{
    public function handle(DataErasureService $erasure, AuditLogger $audit): int
    {
        $cutoff = now('UTC')->subDays(User::DEACTIVATION_GRACE_DAYS)->format('Y-m-d H:i:sP');
        $eligible = User::query()->whereIn('role', ['citizen', 'staff'])
            ->where('status', 'inactive')->where('deactivated_at', '<=', $cutoff);

        if (! $this->option('force')) {
            $this->info("Accounts eligible for deletion: {$eligible->count()}");

            return self::SUCCESS;
        }

        return $audit->withinBackgroundExecution(function () use ($eligible, $erasure, $audit): int {
            $deleted = 0;
            $failed = 0;

            foreach ((clone $eligible)->select('id')->lazyById() as $candidate) {
                try {
                    $deleted += (int) DB::transaction(function () use ($eligible, $candidate, $erasure): bool {
                        $user = (clone $eligible)->lockForUpdate()->find($candidate->id);

                        if ($user === null) {
                            return false;
                        }

                        $this->purge($user, $erasure);

                        return true;
                    });
                } catch (Throwable $exception) {
                    report($exception);
                    $failed++;

                    try {
                        $audit->log('account_deactivation.purge_failed', $candidate);
                    } catch (Throwable $auditException) {
                        report($auditException);
                    }
                }
            }

            $this->info("Accounts deleted: {$deleted}. Accounts that could not be deleted: {$failed}.");

            return $failed === 0 ? self::SUCCESS : self::FAILURE;
        });
    }

    private function purge(User $user, DataErasureService $erasure): void
    {
        $profile = $user->citizenProfile()->lockForUpdate()->first();
        if ($profile !== null) {
            $profile->forceFill(['user_id' => null, 'full_name' => $profile->full_name ?: $user->name])->save();
            ServiceRequest::query()->where('user_id', $user->id)->whereNull('citizen_profile_id')
                ->update(['citizen_profile_id' => $profile->id]);
        }

        ServiceRequest::query()->where('user_id', $user->id)->update(['user_id' => null]);
        $user->employeeProfile()->update(['user_id' => null]);
        Ticket::query()->where('user_id', $user->id)->update(['user_id' => null, 'status' => Ticket::CLOSED]);
        $user->notifications()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        if ($user->email !== null) {
            Password::broker()->deleteToken($user);
        }

        // Retain the resident's in-person checks and remove account-linked online evidence before its rows cascade.
        $user->identityVerifications()->where('verification_method', IdentityVerification::IN_PERSON)->update(['user_id' => null]);
        $erasure->deleteIdentityEvidence($user->identityVerifications()->lockForUpdate()->get());

        if (! $user->delete()) {
            throw new RuntimeException('The account could not be deleted.');
        }
    }
}
