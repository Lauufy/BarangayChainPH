<?php

namespace App\Services;

use App\Models\CitizenProfile;
use App\Models\IdentityVerification;
use App\Models\ResidentLinkRequest;
use App\Models\ServiceRequest;
use App\Models\User;
use Closure;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResidentLinkService
{
    public function __construct(private AuditLogger $audit) {}

    public function request(User $account, string $residentNumber): void
    {
        $this->transaction(function () use ($account, $residentNumber): void {
            $account = User::query()->lockForUpdate()->findOrFail($account->id);
            abort_unless($account->isCitizen() && $account->status === 'active', 403);

            if (ResidentLinkRequest::query()->where('user_id', $account->id)
                ->whereIn('status', [ResidentLinkRequest::PENDING, ResidentLinkRequest::APPROVED])->exists()) {
                return;
            }

            $link = ResidentLinkRequest::query()->create([
                'user_id' => $account->id,
                'resident_id' => CitizenProfile::query()->activeInRegistry()->where('resident_number', $residentNumber)->value('id'),
                'status' => ResidentLinkRequest::PENDING,
            ]);

            $this->audit->log('resident_link.requested', $link, newValues: [
                'account_id' => $account->id, 'resident_id' => $link->resident_id, 'result' => 'pending',
            ], actor: $account);
        });
    }

    /** @return array{name: string, date_of_birth: ?string, profile_fingerprint: string} */
    public function captureIdentity(User $account, ?CitizenProfile $profile): array
    {
        return [
            'name' => $account->name,
            'date_of_birth' => $profile?->date_of_birth?->toDateString(),
            'profile_fingerprint' => $this->profileFingerprint($profile),
        ];
    }

    /** @return array{verification: ?IdentityVerification, identity: ?array, issue: ?string, token: string} */
    public function comparison(ResidentLinkRequest $link, ?User $account, ?CitizenProfile $signup, ?CitizenProfile $resident, ?IdentityVerification $verification): array
    {
        $identity = $verification?->isVerified()
            ? ($verification->approved_identity ?? $this->legacyIdentity($account, $signup, $verification))
            : null;
        $issue = match (true) {
            ! $account?->isCitizen() || $account->status !== 'active' => 'The citizen account is unavailable.',
            ! $verification?->isVerified() => 'Wait for online identity verification to be approved.',
            blank($identity['name'] ?? null) || blank($identity['date_of_birth'] ?? null) => 'The approved verification does not contain comparison details. Contact the resident to confirm their identity through the barangay office.',
            ! $resident || $resident->superseded_by_profile_id || $resident->user_id || ! $this->isOnSite($resident)
                || ResidentLinkRequest::query()->where('resident_id', $resident->id)->where('status', ResidentLinkRequest::APPROVED)->exists() => 'The requested record is unavailable for linking.',
            $this->normalizeName($identity['name']) !== $this->normalizeName($resident->full_name)
                || $this->normalizeName($identity['name']) !== $this->normalizeName($account->name)
                || $identity['date_of_birth'] !== $resident->date_of_birth?->toDateString() => 'The verified name or birth date does not match the resident record.',
            $signup && $this->hasProfileConflict($signup, $account, $identity) => 'The signup profile has existing records or profile changes. Review the records before proceeding.',
            ServiceRequest::query()->where('citizen_profile_id', $resident->id)
                ->whereNotNull('user_id')->where('user_id', '!=', $account->id)->exists() => 'The resident has applications recorded under a different account. Review the records before proceeding.',
            default => null,
        };

        $token = $this->fingerprint([
            $link->id, $verification?->id, $verification?->status, $identity,
            $account?->name, $resident?->id, $resident?->user_id, $resident?->full_name,
            $resident?->date_of_birth?->toDateString(), $this->profileFingerprint($signup), $issue,
        ]);

        return compact('verification', 'identity', 'issue', 'token');
    }

    public function approve(ResidentLinkRequest $link, User $reviewer, string $token): void
    {
        $this->decide($link, $reviewer, ResidentLinkRequest::APPROVED, $token);
    }

    public function reject(ResidentLinkRequest $link, User $reviewer, string $reason): void
    {
        $this->decide($link, $reviewer, ResidentLinkRequest::REJECTED, reason: $reason);
    }

    private function decide(ResidentLinkRequest $link, User $reviewer, string $decision, ?string $token = null, ?string $reason = null): void
    {
        $this->transaction(function () use ($link, $reviewer, $decision, $token, $reason): void {
            $account = User::query()->lockForUpdate()->find($link->user_id);
            $link = ResidentLinkRequest::query()->lockForUpdate()->findOrFail($link->id);

            if ($link->status === $decision) {
                return;
            }

            if ($link->status !== ResidentLinkRequest::PENDING) {
                $this->fail('This request already has a decision.');
            }

            $verification = $account?->identityVerifications()->latest('id')->lockForUpdate()->first();
            $signupId = $account?->citizenProfile()->value('id');
            $profiles = CitizenProfile::query()->whereKey(array_filter([$signupId, $link->resident_id]))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $signup = $profiles->get($signupId);
            $resident = $profiles->get($link->resident_id);

            if ($decision === ResidentLinkRequest::APPROVED) {
                $comparison = $this->comparison($link, $account, $signup, $resident, $verification);
                if ($comparison['issue'] !== null) {
                    $this->fail($comparison['issue']);
                }

                if (! hash_equals($comparison['token'], (string) $token)) {
                    $this->fail('The records changed. Reload the comparison before approving.');
                }

                CitizenProfile::withoutTimestamps(function () use ($signup, $resident, $account): void {
                    if ($signup) {
                        $signup->forceFill(['user_id' => null, 'superseded_by_profile_id' => $resident->id])->save();
                    }

                    $resident->forceFill(['user_id' => $account->id])->save();
                });
            } elseif ($account?->status === 'active' && ! $verification?->isVerified()) {
                $this->fail('Wait for online identity verification to be approved before deciding this request.');
            }

            $link->update([
                'status' => $decision,
                'verification_id' => $verification?->isVerified() ? $verification->id : null,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now('UTC'),
                'rejection_reason' => $reason,
            ]);

            $this->audit->log('resident_link.'.$decision, $link, ['status' => ResidentLinkRequest::PENDING], [
                'account_id' => $link->user_id, 'resident_id' => $link->resident_id,
                'status' => $decision, 'reason_code' => $reason,
                'superseded_profile_id' => $decision === ResidentLinkRequest::APPROVED ? $signup?->id : null,
            ], actor: $reviewer);
        });
    }

    private function isOnSite(CitizenProfile $profile): bool
    {
        return $profile->registered_by !== null || $profile->serviceRequests()->where('submission_channel', 'walk_in')->exists();
    }

    private function legacyIdentity(?User $account, ?CitizenProfile $profile, IdentityVerification $verification): ?array
    {
        // A legacy approval can use current values only if both rows predate the review.
        if (! $account?->updated_at || ! $profile?->updated_at || ! $verification->reviewed_by
            || ! $verification->reviewed_at || $verification->citizen_profile_id !== $profile->id
            || $account->updated_at >= $verification->reviewed_at || $profile->updated_at >= $verification->reviewed_at) {
            return null;
        }

        return $this->captureIdentity($account, $profile);
    }

    private function hasProfileConflict(CitizenProfile $profile, User $account, array $identity): bool
    {
        return $profile->registered_by !== null || $profile->superseded_by_profile_id !== null
            || filled($profile->photo_path) || filled($profile->street) || filled($profile->contact_phone) || filled($profile->contact_email)
            || (filled($profile->full_name) && $this->normalizeName($profile->full_name) !== $this->normalizeName($identity['name']))
            || $profile->serviceRequests()->exists()
            || ServiceRequest::query()->where('user_id', $account->id)->exists()
            || $profile->identityVerifications()->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $account->id))->exists()
            || ! hash_equals($identity['profile_fingerprint'] ?? '', $this->profileFingerprint($profile));
    }

    private function profileFingerprint(?CitizenProfile $profile): string
    {
        $values = $profile?->getRawOriginal() ?? [];
        unset($values['updated_at']);
        ksort($values);

        return $this->fingerprint($values);
    }

    private function fingerprint(array $values): string
    {
        return hash_hmac('sha256', json_encode($values, JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function normalizeName(?string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim((string) $name)));
    }

    private function transaction(Closure $operation): void
    {
        $detector = new ConcurrencyErrorDetector;

        try {
            retry([75, 150, 350], fn () => DB::transaction($operation), when: $detector->causedByConcurrencyError(...));
        } catch (QueryException $exception) {
            if (! $detector->causedByConcurrencyError($exception)) {
                throw $exception;
            }

            $this->fail('The records are being updated. Please try again.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['resident_link' => $message]);
    }
}
