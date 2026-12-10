<?php

namespace App\Services;

use App\Models\DataSubjectRequest;
use App\Models\IdentityVerification;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

// Removes a citizen's personal data but keeps issued permits.
class DataErasureService
{
    public function __construct(private SupabaseStorage $storage) {}

    /** @return array{deleted_requests: int, kept_permits: int, files: int} */
    public function erase(User $user, ?User $actor = null): array
    {
        if (! $user->isCitizen()) {
            throw new RuntimeException('Only citizen accounts can be erased.');
        }

        if (filled($user->erased_at)) {
            throw new RuntimeException('This account was already erased.');
        }

        $paths = [];
        $deleted = 0;
        $kept = 0;
        $identityFilesDeleted = 0;

        DB::transaction(function () use ($user, $actor, &$paths, &$deleted, &$kept, &$identityFilesDeleted): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            // Identity file paths remain in the database until all private evidence is deleted.
            $profile = $lockedUser->citizenProfile()->lockForUpdate()->first();
            $archivedProfiles = $profile
                ? $profile->newQuery()->where('superseded_by_profile_id', $profile->id)->lockForUpdate()->get()
                : collect();

            $verifications = $lockedUser->identityVerifications()->lockForUpdate()->get();
            if ($profile && $lockedUser->hasBarangayCredentials()) {
                $verifications = $verifications->merge($profile->identityVerifications()
                    ->whereNull('user_id')->where('verification_method', IdentityVerification::IN_PERSON)
                    ->lockForUpdate()->get());
            }

            $identityFilesDeleted = $this->deleteIdentityEvidence($verifications);

            foreach (ServiceRequest::where('user_id', $user->id)->get() as $request) {
                if ($request->issuedDocuments()->exists()) {
                    // Issued permits are official records. Keep them, but remove the chat text.
                    $request->ticket?->messages()->delete();
                    $kept++;

                    continue;
                }

                $paths = array_merge($paths, $this->removeRequest($request));
                $deleted++;
            }

            IdentityVerification::whereKey($verifications->modelKeys())->delete();
            // Keep the pseudonymous resident record and official permit links, while erasing profile PII.
            $anonymousProfile = [
                'user_id' => null,
                'full_name' => null,
                'date_of_birth' => null,
                'address' => null,
                'barangay' => null,
                'civil_status' => null,
                'nationality' => null,
                'religion' => null,
                'gender' => null,
                'house_number' => null,
                'street' => null,
                'city_municipality' => null,
                'province' => null,
                'zip_code' => null,
                'place_of_birth' => null,
                'occupation' => null,
                'contact_phone' => null,
                'contact_email' => null,
                'photo_path' => null,
            ];
            if ($profile) {
                $archivedProfiles->push($profile);
            }
            foreach ($archivedProfiles as $residentProfile) {
                $paths[] = $residentProfile->photo_path;
                $residentProfile->forceFill($anonymousProfile)->save();
            }

            if (Schema::hasTable('notifications')) {
                DB::table('notifications')
                    ->where('notifiable_type', $user->getMorphClass())
                    ->where('notifiable_id', $user->id)
                    ->delete();
            }

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            // The account stays as an empty shell so old records still point somewhere.
            $lockedUser->forceFill([
                'name' => 'Erased User '.$lockedUser->id,
                'email' => "erased+{$lockedUser->id}@invalid.local",
                'email_verified_at' => null,
                'phone' => null,
                'phone_verified_at' => null,
                'google_id' => null,
                'google_password_setup_required' => false,
                'password' => Str::random(64),
                'remember_token' => null,
                'consent_ip' => null,
                'two_factor_enabled' => false,
                'status' => 'erased',
                'erased_at' => now(),
            ])->save();

            $privacyRequests = DataSubjectRequest::query()
                ->where('user_id', $lockedUser->id)
                ->where('type', 'erasure')
                ->whereIn('status', ['pending', 'in_review'])
                ->lockForUpdate()
                ->get();

            foreach ($privacyRequests as $privacyRequest) {
                $handledAt = now();
                $previousStatus = $privacyRequest->status;
                $privacyRequest->update([
                    'status' => 'completed',
                    'details' => null,
                    'handled_by' => $actor?->id,
                    'handled_at' => $handledAt,
                    'note' => "Erased. {$kept} issued permit(s) kept for legal retention.",
                ]);

                app(AuditLogger::class)->log(
                    'privacy.data_subject_request_completed',
                    $privacyRequest,
                    ['status' => $previousStatus],
                    ['status' => 'completed', 'handled_by' => $actor?->id, 'handled_at' => $handledAt],
                    actor: $actor
                );
            }
        });

        $files = $identityFilesDeleted + $this->deleteFiles($paths);

        try {
            app(AuditLogger::class)->log(
                'privacy.erasure_completed',
                $user,
                newValues: [
                    'deleted_requests' => $deleted,
                    'kept_permits' => $kept,
                    'files_deleted' => $files,
                ],
                actor: $actor
            );
        } catch (\Throwable $exception) {
            report($exception);
        }

        return ['deleted_requests' => $deleted, 'kept_permits' => $kept, 'files' => $files];
    }

    /** @param iterable<IdentityVerification> $verifications */
    public function deleteIdentityEvidence(iterable $verifications): int
    {
        $paths = [];
        foreach ($verifications as $verification) {
            $paths[] = $verification->document_path;
            $paths[] = $verification->document_back_key;
            $paths[] = $verification->selfie_path;
            foreach ($verification->revision_history ?? [] as $revision) {
                $paths = array_merge($paths, array_values($revision['previous_files'] ?? []));
            }
        }

        $deleted = 0;
        foreach (array_unique(array_filter($paths)) as $path) {
            if (! Storage::disk('supabase')->exists($path)) {
                continue;
            }

            if (! $this->storage->delete($path)) {
                throw new RuntimeException('Identity evidence could not be deleted. The erasure can be retried.');
            }

            $deleted++;
        }

        return $deleted;
    }

    // Deletes one application that has no issued permit (used by the retention job).
    public function deleteRequest(ServiceRequest $request): void
    {
        $paths = DB::transaction(fn () => $this->removeRequest($request));

        $this->deleteFiles($paths);
    }

    // Deletes the application, its ticket, and returns the file paths to remove.
    private function removeRequest(ServiceRequest $request): array
    {
        // Works once your ServiceRequest model has attachmentPaths() (see notes).
        $paths = method_exists($request, 'attachmentPaths')
            ? collect($request->attachmentPaths())->all()
            : [];

        if ($ticket = $request->ticket) {
            $ticket->messages()->delete();
            $ticket->delete();
        }

        $request->delete();

        return $paths;
    }

    private function deleteFiles(array $paths): int
    {
        $count = 0;

        foreach (array_unique(array_filter($paths)) as $path) {
            $this->storage->delete($path);
            $count++;
        }

        return $count;
    }
}
