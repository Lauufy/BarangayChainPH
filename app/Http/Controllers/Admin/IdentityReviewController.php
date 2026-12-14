<?php

namespace App\Http\Controllers\Admin;

use App\Exports\AuditLogsExport;
use App\Exports\IdentityVerificationsExport;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Notifications\CitizenSubmissionReceived;
use App\Notifications\IdentityVerificationReviewed;
use App\Services\SupabaseStorage;
use App\Support\AdminTableQuery;
use App\Support\CacheVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Reviews citizen identity verification submissions. */
class IdentityReviewController extends Controller
{
    public function __construct(private SupabaseStorage $supabaseStorage) {}

    // List all applications with counts and latest dates
    public function index(Request $request, IdentityVerificationsExport $export): View
    {
        if (! AdminTableQuery::fullPage($request)) {
            AdminTableQuery::filters($request);

            return view('admin.identity-verifications.index', ['fullPage' => false]);
        }

        return view('admin.identity-verifications.index', [
            'fullPage' => true,
            'statsData' => $this->statsData(),
            'tableData' => $this->tableData($request, $export),
        ]);
    }

    public function sectionStats(): View
    {
        return view('admin.identity-verifications.partials.stats', $this->statsData());
    }

    private function statsData(): array
    {
        $stats = CacheVersion::remember('admin.identity-verifications', 'admin.identity-verifications.stats', 60, function () {
            return IdentityVerification::query()
                ->where('status', '!=', IdentityVerification::DRAFT)
                ->selectRaw('status, count(*) as total, max(submitted_at) as last_submitted, max(reviewed_at) as last_reviewed')
                ->groupBy('status')
                ->get()
                ->keyBy('status');
        });

        $counts = $stats->pluck('total', 'status');

        return [
            'counts' => $counts,
            'latest' => [
                'pending' => $stats[IdentityVerification::PENDING]->last_submitted ?? null,
                'verified' => $stats[IdentityVerification::VERIFIED]->last_reviewed ?? null,
                'rejected' => $stats[IdentityVerification::REJECTED]->last_reviewed ?? null,
            ],
        ];
    }

    public function sectionTable(Request $request, IdentityVerificationsExport $export): View
    {
        return view('admin.identity-verifications.partials.table', $this->tableData($request, $export));
    }

    private function tableData(Request $request, IdentityVerificationsExport $export): array
    {
        $perPage = $request->integer('per_page', 10);
        $perPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 10;

        $filters = AdminTableQuery::filters($request);
        $search = AdminTableQuery::search($request);
        $status = $request->query('identity-verifications_status');
        $query = $export->query($request)
            ->when(in_array($status, ['pending', 'resubmission_required', 'verified', 'rejected'], true), fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($match) use ($search): void {
                AdminTableQuery::matches($match, $search, ['status']);
                $match->orWhereHas('user', fn ($user) => AdminTableQuery::matches($user, $search, ['name', 'email']))
                    ->orWhereHas('citizenProfile', fn ($resident) => AdminTableQuery::matches($resident, $search, ['full_name', 'resident_number']));
            }));
        AdminTableQuery::dates($query, $filters, 'submitted_at');

        return [
            'verifications' => AdminTableQuery::order($query, $filters, 'submitted_at')->paginate($perPage)
                ->setPath(route('admin.identity-verification.index'))->withQueryString(),
        ];
    }

    // Show one application
    public function show(Request $request, IdentityVerification $verification, AuditLogsExport $auditExport)
    {
        abort_if($verification->status === IdentityVerification::DRAFT, 404);

        $verification->load('user.citizenProfile', 'citizenProfile', 'reviewer');
        $user = $verification->user;
        $profile = $verification->citizenProfile ?? $user?->citizenProfile;
        $citizenName = $user?->name ?? $profile?->full_name ?? 'Resident';
        $documentUrl = route('admin.identity-verification.document', $verification);
        $evidence = $this->evidenceFor($verification);
        $documentBackUrl = route('admin.identity-verification.document-back', $verification);
        $selfieUrl = route('admin.identity-verification.selfie', $verification);
        $fields = [
            'Name' => $citizenName,
            'Date of birth' => $profile?->date_of_birth?->format('M j, Y'),
            'Gender' => $profile?->gender,
            'Civil status' => $profile?->civil_status,
            'Nationality' => $profile?->nationality,
            'Place of birth' => $profile?->place_of_birth,
            'Religion' => $profile?->religion,
            'Occupation' => $profile?->occupation,
            'Phone' => $verification->isInPerson() ? $profile?->contact_phone : $user?->phone,
        ];
        $wideFields = [
            'Email' => $verification->isInPerson() ? $profile?->contact_email : $user?->email,
            'Address' => $profile?->address,
        ];
        $selfieCaption = ! $verification->selfie_path
            ? 'Not provided'
            : ($verification->selfie_source === 'camera' ? 'Taken with the camera' : 'Uploaded photo');

        return view('admin.identity-verifications.show', [
            'verification' => $verification,
            'profile' => $profile,
            'user' => $user,
            'citizenName' => $citizenName,
            'documentUrl' => $documentUrl,
            'documentBackUrl' => $documentBackUrl,
            'selfieUrl' => $selfieUrl,
            'fields' => $fields,
            'wideFields' => $wideFields,
            'selfieCaption' => $selfieCaption,
            // The ID images are deleted after approval, so their paths are empty
            'idDeleted' => blank($verification->document_path),
            'isImage' => filled($verification->document_path)
                && ! str_ends_with($verification->document_path, '.pdf'),
            'evidence' => $evidence,
            'hasBackDocument' => isset($evidence['document_back_key']) && filled($verification->document_back_key),
            'isBackImage' => filled($verification->document_back_key)
                && ! str_ends_with($verification->document_back_key, '.pdf'),
            'processingHistory' => AuditLog::query()->forSubject($verification)->latest('created_at')->limit(25)->get()
                ->map(fn (AuditLog $log): array => $auditExport->tableRow($log)),
        ]);
    }

    // Open the uploaded ID
    public function document(IdentityVerification $verification): RedirectResponse
    {
        abort_if($verification->status === IdentityVerification::DRAFT, 404);
        abort_unless($verification->document_path, 404);

        return redirect()->away(
            $this->supabaseStorage->temporaryUrl($verification->document_path, now()->addMinutes(10))
        );
    }

    private function evidenceFor(IdentityVerification $verification): array
    {
        $type = config('identity_documents')[$verification->document_type] ?? [];
        $items = IdentityVerification::EVIDENCE;
        $items['document_path'] = $type['front_label'] ?? $items['document_path'];
        if (! ($type['has_back'] ?? false)) {
            unset($items['document_back_key']);
        }

        return $items;
    }

    public function previousEvidence(IdentityVerification $verification, int $revision, string $item): RedirectResponse
    {
        abort_if($verification->isVerified(), 404);
        $path = $verification->revision_history[$revision]['previous_files'][$item] ?? null;
        abort_unless($path && isset($this->evidenceFor($verification)[$item]), 404);

        return redirect()->away($this->supabaseStorage->temporaryUrl($path, now()->addMinutes(10)));
    }

    // Open the back of the uploaded ID.
    public function documentBack(IdentityVerification $verification): RedirectResponse
    {
        abort_if($verification->status === IdentityVerification::DRAFT, 404);
        abort_unless(isset($this->evidenceFor($verification)['document_back_key'])
            && $verification->document_back_key, 404);

        return redirect()->away(
            $this->supabaseStorage->temporaryUrl($verification->document_back_key, now()->addMinutes(10))
        );
    }

    // Open the selfie
    public function selfie(IdentityVerification $verification): RedirectResponse
    {
        abort_if($verification->status === IdentityVerification::DRAFT, 404);
        abort_unless($verification->selfie_path, 404);

        return redirect()->away(
            $this->supabaseStorage->temporaryUrl($verification->selfie_path, now()->addMinutes(10))
        );
    }

    public function requestResubmission(Request $request, IdentityVerification $verification)
    {
        $input = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'distinct', Rule::in(array_keys($this->evidenceFor($verification)))],
        ]);

        DB::transaction(function () use ($request, $verification, $input) {
            $locked = IdentityVerification::lockForUpdate()->findOrFail($verification->id);
            abort_unless($locked->isPending(), 409);
            $history = $locked->revision_history ?? [];
            $history[] = [...$input, 'requested_by' => $request->user()->id, 'requested_at' => now()->toISOString()];
            $locked->forceFill(['status' => IdentityVerification::RESUBMISSION_REQUIRED, 'revision_history' => $history])->save();
            $locked->user->notify(new CitizenSubmissionReceived(
                'Identity resubmission required', $input['reason'], route('citizen.identity-verification')
            ));
        });

        return back()->with('success', 'The citizen has been asked to replace the selected evidence.');
    }

    public function approve(Request $request, IdentityVerification $verification)
    {
        abort_if($verification->isInPerson(), 409);

        $route = 'admin.identity-verification.index';

        $updated = DB::transaction(function () use ($verification, $request): bool {
            $account = User::query()->lockForUpdate()->findOrFail($verification->user_id);
            $locked = IdentityVerification::query()->lockForUpdate()->find($verification->getKey());

            if (! $locked || $locked->status !== IdentityVerification::PENDING) {
                return false;
            }

            $locked->status = IdentityVerification::VERIFIED;
            $locked->reviewed_by = $request->user()->id;
            $locked->reviewed_at = now();
            $locked->rejection_reason = null;
            $profile = $locked->citizenProfile()->lockForUpdate()->first()
                ?? $account->citizenProfile()->lockForUpdate()->first();
            $profileValues = $profile?->getRawOriginal() ?? [];
            unset($profileValues['updated_at']);
            ksort($profileValues);
            $locked->approved_identity = [
                'name' => $account->name,
                'date_of_birth' => $profile?->date_of_birth?->toDateString(),
                'profile_fingerprint' => hash_hmac('sha256', json_encode($profileValues, JSON_THROW_ON_ERROR), config('app.key')),
            ];

            return $locked->save();
        });

        if (! $updated) {
            $verification->refresh();

            if ($verification->isVerified()) {
                $cleanupComplete = $this->deleteIdImages($verification);

                return redirect()->route($route)->with(
                    $cleanupComplete ? 'success' : 'error',
                    $cleanupComplete
                        ? 'Evidence cleanup completed.'
                        : 'Some identity evidence could not be deleted. Retry cleanup from the review page.'
                );
            }

            return redirect()->route($route)->with('error', 'This application is no longer pending. Refresh the list to see its status.');
        }

        $verification->refresh();

        // A mail problem must never undo the decision
        try {
            $verification->user->notify(new IdentityVerificationReviewed($verification));
        } catch (\Throwable $exception) {
            report($exception);
        }

        // After approval the ID images are no longer needed
        if (! $this->deleteIdImages($verification)) {
            return redirect()->route($route)->with(
                'error',
                'The application was verified, but some identity evidence could not be deleted. Retry cleanup from the review page.'
            );
        }

        return redirect()->route($route)->with('success', 'The application was verified.');
    }

    // Delete the front and back of the ID (the selfie stays for the Digital ID card).
    // A path is cleared only after its file is deleted, so a failed delete can be retried later.
    private function deleteIdImages(IdentityVerification $verification): bool
    {
        $complete = true;
        $history = $verification->revision_history ?? [];
        foreach ($history as $index => $revision) {
            foreach ($revision['previous_files'] ?? [] as $item => $path) {
                if ($this->supabaseStorage->delete($path)) {
                    unset($history[$index]['previous_files'][$item]);
                } else {
                    $complete = false;
                    report(new \RuntimeException('A superseded identity evidence file could not be deleted.'));
                }
            }
        }
        if ($history) {
            $verification->forceFill(['revision_history' => $history])->save();
        }
        foreach (['document_path', 'document_back_key'] as $column) {
            $path = $verification->{$column};

            if (blank($path)) {
                continue;
            }

            if ($this->supabaseStorage->delete($path)) {
                $verification->forceFill([$column => null])->save();
            } else {
                $complete = false;
                report(new \RuntimeException('An identity ID image could not be deleted.'));
            }
        }

        return $complete;
    }
}
