<?php

namespace App\Http\Controllers\Admin;

use App\Exports\AuditLogsExport;
use App\Exports\PermitsExport;
use App\Http\Controllers\Concerns\UpdatesTwoFactor;
use App\Http\Controllers\Controller;
use App\Jobs\RecordPermitOnBlockchain;
use App\Jobs\RevokePermitOnBlockchain;
use App\Models\AuditLog;
use App\Models\BlockchainRecord;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Models\User;
use App\Notifications\ServiceRequestApproved;
use App\Notifications\ServiceRequestRejected;
use App\Services\AuditLogger;
use App\Services\BlockchainRegistry;
use App\Services\DocumentIssuer;
use App\Services\PermitCorrectionFields;
use App\Support\AdminTableQuery;
use App\Support\CacheVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PermitController extends Controller
{
    use UpdatesTwoFactor;

    public function index(Request $request, PermitsExport $export): View
    {
        if (! AdminTableQuery::fullPage($request)) {
            AdminTableQuery::filters($request);

            return view('admin.permits.index', ['fullPage' => false]);
        }

        return view('admin.permits.index', [
            'fullPage' => true,
            'statsData' => $this->statsData(),
            'tableData' => $this->tableData($request, $export),
        ]);
    }

    public function sectionStats(): View
    {
        return view('admin.permits.partials.stats', $this->statsData());
    }

    private function statsData(): array
    {
        return CacheVersion::remember('admin.permits', 'admin.permits.stats', 60, function (): array {
            $byStatus = ServiceRequest::query()
                ->selectRaw('
                    status,
                    COUNT(*) AS total,
                    MIN(created_at) AS oldest_submitted,
                    MAX(created_at) AS latest_submitted,
                    MAX(COALESCE(processed_at, updated_at)) AS latest_activity
                ')
                ->groupBy('status')
                ->get()
                ->keyBy('status');

            $toDate = fn ($value) => $value ? Carbon::parse($value) : null;

            return [
                'counts' => [
                    'total' => $byStatus->sum('total'),
                    'pending' => ($byStatus[ServiceRequest::PENDING]->total ?? 0)
                        + ($byStatus[ServiceRequest::PROCESSING]->total ?? 0),
                    'processing' => $byStatus[ServiceRequest::PROCESSING]->total ?? 0,
                    'completed' => $byStatus[ServiceRequest::APPROVED]->total ?? 0,
                ],
                'latest' => [
                    'total' => $toDate($byStatus->max('latest_submitted')),
                    'pending' => $toDate($byStatus
                        ->only([ServiceRequest::PENDING, ServiceRequest::PROCESSING])
                        ->min('oldest_submitted')),
                    'processing' => $toDate($byStatus[ServiceRequest::PROCESSING]->latest_activity ?? null),
                    'completed' => $toDate($byStatus[ServiceRequest::APPROVED]->latest_activity ?? null),
                ],
            ];
        });
    }

    public function sectionTable(Request $request, PermitsExport $export): View
    {
        return view('admin.permits.partials.table', $this->tableData($request, $export));
    }

    private function tableData(Request $request, PermitsExport $export): array
    {
        $tabs = ['all' => 'All', ServiceRequest::TYPE_NEW => 'Request', ServiceRequest::TYPE_REISSUE => 'Reissue'];
        $statuses = [
            ServiceRequest::PENDING => 'Pending',
            ServiceRequest::PROCESSING => 'Processing',
            ServiceRequest::RESUBMISSION_REQUIRED => 'Resubmission required',
            ServiceRequest::APPROVED => 'Approved',
            ServiceRequest::REJECTED => 'Rejected',
            ServiceRequest::CANCELLED => 'Cancelled',
        ];
        $tab = $request->query('permits_tab');
        $tab = is_string($tab) && isset($tabs[$tab]) ? $tab : 'all';
        $status = $request->query('permits_status');
        $status = is_string($status) && isset($statuses[$status]) ? $status : '';
        $dateFilters = AdminTableQuery::filters($request);
        $sort = AdminTableQuery::direction($dateFilters);
        $search = $request->query('search');
        $search = is_string($search) ? Str::substr(trim($search), 0, 100) : '';
        $perPage = $request->integer('per_page', 10);
        $perPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 10;

        $queryParams = array_filter([
            'permits_tab' => $tab,
            'permits_status' => $status,
            'search' => $search,
            ...$dateFilters,
            'sort' => $dateFilters['sort'] ?? 'newest',
            'per_page' => $perPage,
            'full' => $request->boolean('full') ? 1 : null,
        ], fn ($value): bool => $value !== '' && $value !== null);

        $query = $export->query($request)
            ->with('citizenProfile')
            ->when($tab !== 'all', fn (Builder $query) => $query->where('request_type', $tab))
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status));

        if ($search !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], Str::lower($search)).'%';
            $serviceTypes = collect(config('barangay_services.services'))
                ->filter(fn (array $service): bool => Str::contains($service['title'], $search, ignoreCase: true))
                ->pluck('type');
            $matchingStatuses = array_keys(array_filter($statuses, fn (string $label): bool => Str::contains($label, $search, ignoreCase: true)));

            $query->where(fn (Builder $matches) => $matches
                ->whereRaw("LOWER(applicant_name) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(reference_number) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(permit_number) LIKE ? ESCAPE '!'", [$like])
                ->orWhereIn('service_type', $serviceTypes)
                ->orWhereIn('status', $matchingStatuses));
        }

        AdminTableQuery::dates($query, $dateFilters, 'created_at');
        $requests = AdminTableQuery::order($query, $dateFilters, 'created_at')
            ->paginate($perPage)
            ->setPath(route('admin.permits.index'))
            ->appends($queryParams);

        return compact('requests', 'tabs', 'statuses', 'tab', 'status', 'sort', 'search', 'queryParams');
    }

    public function show(ServiceRequest $serviceRequest, AuditLogsExport $auditExport): View
    {
        $application = $serviceRequest->load([
            'user', 'citizenProfile', 'processor', 'submitter', 'identityChecker',
            'issuedDocuments.blockchainRecord', 'originalIssuedDocument', 'documents',
            'revisions' => fn ($query) => $query->latest('id'),
        ]);
        $status = $application->status;
        $isApproved = $status === ServiceRequest::APPROVED;
        $isOpen = in_array($status, [ServiceRequest::PENDING, ServiceRequest::PROCESSING], true);
        $activeDocuments = $application->issuedDocuments->whereNull('revoked_at');
        $activeDocument = $activeDocuments->sortByDesc('version')->first();
        $currentRecord = $activeDocument?->blockchainRecord;
        [$statusLabel, $statusVariant] = [
            'pending' => ['Pending review', 'warning'],
            ServiceRequest::RESUBMISSION_REQUIRED => ['Resubmission Required', 'warning'],
            'processing' => ['Processing', 'info'],
            'approved' => ['Approved', 'success'],
            'rejected' => ['Rejected', 'danger'],
            'cancelled' => ['Cancelled', 'neutral'],
        ][$status] ?? [ucfirst($status), 'neutral'];

        $details = array_filter([
            'Full name' => $application->applicant_name,
            'Age' => $application->age,
            'Civil status' => $application->civil_status,
            'Contact number' => $application->contact_number,
            'Email' => $application->user?->email ?: $application->citizenProfile?->contact_email,
            'Date submitted' => $application->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? 'Timestamp unavailable',
            'Permit number' => $application->permit_number,
            'Prints remaining' => $isApproved
                ? $application->printsRemaining().' of '.$application->effectivePrintLimit()
                : null,
        ], fn ($value) => filled($value));

        $fieldLabels = collect($application->serviceConfig()['fields'] ?? [])->pluck('label', 'key');
        $requestDetails = ['Purpose' => $application->purpose];
        if ($application->isReissue()) {
            $requestDetails['Original document number'] = $application->originalIssuedDocument?->document_number;
            $requestDetails['Current address'] = $application->address;
        }

        foreach ($application->details ?? [] as $key => $value) {
            $requestDetails[$fieldLabels[$key] ?? ucfirst(str_replace('_', ' ', $key))] = $value;
        }

        $requestDetails = [
            'Request type' => $application->isReissue() ? 'Reissue' : 'New',
            'Date approved' => $application->approved_at?->timezone('Asia/Manila')->format('M j, Y g:i A'),
            'Date issued' => $activeDocument?->issued_at?->timezone('Asia/Manila')->format('M j, Y g:i A'),
            'Expiry date' => $activeDocument?->expires_at?->timezone('Asia/Manila')->format('M j, Y'),
        ] + $requestDetails;
        $requestDetails['Cancellation reason'] = $application->cancellation_reason;
        $requestDetails = array_filter($requestDetails, fn ($value) => filled($value));

        return view('admin.permits.review', [
            'application' => $application,
            'reviewers' => User::query()->whereIn('role', ['staff', 'admin'])->get()
                ->filter(fn (User $user) => $user->hasPermission('permits.review'))->values(),
            'status' => $status,
            'isApproved' => $isApproved,
            'isOpen' => $isOpen,
            'activeDocuments' => $activeDocuments,
            'activeDocument' => $activeDocument,
            'currentRecord' => $currentRecord,
            'correctionFields' => PermitCorrectionFields::for($application),
            'statusLabel' => $statusLabel,
            'statusVariant' => $statusVariant,
            'details' => $details,
            'requestDetails' => $requestDetails,
            'processingHistory' => AuditLog::query()->forSubject($application)->latest('created_at')->limit(25)->get()
                ->map(fn (AuditLog $log): array => $auditExport->tableRow($log)),
        ]);
    }

    /** Record physical handover only after the active document is confirmed on chain. */
    public function recordRelease(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $request->validate([
            'document_id' => ['required', 'integer'],
            'release_method' => ['required', 'string', Rule::in(array_keys(IssuedDocument::RELEASE_METHODS))],
        ]);
        $selectedDocument = $serviceRequest->issuedDocuments()->findOrFail($data['document_id']);

        $recorded = DB::transaction(function () use ($request, $serviceRequest, $selectedDocument, $data): bool {
            $application = ServiceRequest::query()->whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();
            if ($application->status !== ServiceRequest::APPROVED) {
                return false;
            }

            $document = IssuedDocument::query()
                ->where('service_request_id', $application->id)
                ->whereNull('revoked_at')
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();
            if (! $document?->is($selectedDocument) || $document->release_method
                || $document->blockchainRecord?->issuanceState() !== 'confirmed') {
                return false;
            }

            if ($document->isBeta()) {
                $request->validate(['beta_acknowledged' => 'accepted'], [
                    'beta_acknowledged.accepted' => 'Confirm that this is a simulated release for testing only.',
                ]);
            }

            $document->update([
                'release_method' => $data['release_method'],
                'released_by' => $request->user()->id,
                'released_at' => now(),
            ]);

            return true;
        });

        return redirect()->route('admin.document-authentication.index', ['document' => $selectedDocument->id])->with(
            $recorded ? 'success' : 'error',
            $recorded
                ? ($selectedDocument->isBeta() ? 'Simulated beta release recorded.' : 'Physical document release was recorded.')
                : 'Release could not be recorded. Open the active, blockchain-confirmed permit version and check its release record.'
        );
    }

    /** Explicit Pending -> Processing transition; opening the detail page stays read-only. */
    public function startReview(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $actor = $request->user();
        $updated = DB::transaction(function () use ($serviceRequest, $actor): bool {
            $locked = ServiceRequest::whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ServiceRequest::PENDING) {
                return false;
            }

            $locked->update([
                'status' => ServiceRequest::PROCESSING,
                'processed_by' => $actor->id,
                'processed_at' => now(),
            ]);

            return true;
        });

        if (! $updated) {
            return $this->back($serviceRequest, 'error', 'This application is no longer pending. Refresh to see its current review status.');
        }

        try {
            $serviceRequest->fresh()->ticket?->postSystemMessage('Your request is now being processed by the barangay.');
        } catch (Throwable $e) {
            report($e);
        }

        return $this->back($serviceRequest, 'success', 'Review started. You are assigned as the reviewer.');
    }

    /** Reassigns a Processing application to another authorized reviewer. */
    public function reassignReviewer(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $request->validate([
            'reviewer_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        $reviewer = User::findOrFail($data['reviewer_id']);
        if (! in_array($reviewer->role, ['staff', 'admin'], true) || ! $reviewer->hasPermission('permits.review')) {
            throw ValidationException::withMessages(['reviewer_id' => 'Choose an authorized permit reviewer.']);
        }

        $updated = DB::transaction(function () use ($serviceRequest, $reviewer): bool {
            $locked = ServiceRequest::whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ServiceRequest::PROCESSING) {
                return false;
            }
            if ((int) $locked->processed_by === (int) $reviewer->id) {
                return false;
            }

            $locked->update(['processed_by' => $reviewer->id]);

            return true;
        });

        if (! $updated) {
            return $this->back($serviceRequest, 'error', 'Reviewer assignment was not changed. Refresh the application and try again.');
        }

        return $this->back($serviceRequest, 'success', 'The application was reassigned to '.$reviewer->name.'.');
    }

    /** Streams a citizen's uploaded requirement from private storage. Never a public link. */
    public function document(ServiceRequest $serviceRequest, ServiceRequestDocument $document): StreamedResponse
    {
        abort_unless($document->service_request_id === $serviceRequest->id, 404);

        $disk = Storage::disk($document->disk);

        abort_unless($disk->exists($document->path), 404);

        app(AuditLogger::class)->log(
            'requirement_document_viewed',
            $serviceRequest,
            note: "Viewed {$document->label} ({$document->original_name})."
        );

        $stream = $disk->readStream($document->path);

        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $document->original_name),
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function approve(
        Request $request,
        ServiceRequest $serviceRequest,
        DocumentIssuer $documentIssuer,
        BlockchainRegistry $registry
    ): RedirectResponse {
        $expiresAt = $this->validatedExpiry($request);

        try {
            $document = $documentIssuer->issue($serviceRequest, $expiresAt, $request->user()->id);
        } catch (\App\Exceptions\PaymentRequired $e) {
            app(AuditLogger::class)->log('payment.issuance_failed', $serviceRequest);

            return $this->back($serviceRequest, 'error', $e->getMessage());
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'The original document is no longer available for replacement.') {
                return $this->back($serviceRequest, 'error', $e->getMessage());
            }

            if (str_starts_with($e->getMessage(), 'Only ') || str_starts_with($e->getMessage(), 'An issued document')) {
                return $this->back($serviceRequest, 'error', 'This application is no longer assigned to you for review or has already received a decision. Refresh to see its current status.');
            }

            report($e);

            return $this->back(
                $serviceRequest,
                'error',
                'The application could not be approved because its PDF document could not be generated or stored. Please try again.'
            );
        } catch (Throwable $e) {
            report($e);

            return $this->back(
                $serviceRequest,
                'error',
                'The application could not be approved because its PDF document could not be generated or stored. Please try again.'
            );
        }

        // A repeat click returns the existing document, so only notify the first time
        if ($document->wasRecentlyCreated) {
            $contractInfo = $registry->contractInfo();
            $this->recordOnBlockchain($document, ($contractInfo['paused'] ?? false) === true);

            $approved = $serviceRequest->fresh(['user', 'ticket']);

            $this->notify($approved, new ServiceRequestApproved($approved));

            $approved->ticket?->postSystemMessage(
                'Your request was approved. Your PDF will be available on the Documents page after blockchain confirmation.',
                close: true
            );
        }

        return $this->back($serviceRequest, 'success', 'The application was approved and its authenticated PDF was generated successfully.');
    }

    public function reissue(Request $request, ServiceRequest $serviceRequest, DocumentIssuer $documentIssuer): RedirectResponse
    {
        $expiresAt = $this->validatedExpiry($request);

        try {
            $document = $documentIssuer->reissue($serviceRequest, $expiresAt);
        } catch (\App\Exceptions\PaymentRequired $e) {
            app(AuditLogger::class)->log('payment.reissue_failed', $serviceRequest);

            return $this->back($serviceRequest, 'error', $e->getMessage());
        } catch (Throwable $e) {
            if ($e instanceof RuntimeException && $e->getMessage() === 'A citizen reissue is already in progress.') {
                return $this->back($serviceRequest, 'error', $e->getMessage());
            }
            report($e);

            return $this->back(
                $serviceRequest,
                'error',
                'The document could not be reissued. The existing document remains unchanged. Please try again.'
            );
        }

        $previousDocument = IssuedDocument::query()
            ->where('service_request_id', $document->service_request_id)
            ->where('version', $document->version - 1)
            ->firstOrFail();

        $this->revokeOnBlockchain($previousDocument);
        $this->recordOnBlockchain($document);

        return $this->back($serviceRequest, 'success', "Document reissued successfully. New document version: {$document->version}.");
    }

    // Tries again to record a permit on the blockchain (for when the first try failed)
    public function retryBlockchain(ServiceRequest $serviceRequest): RedirectResponse
    {
        // The current document that is not recorded yet, or needs its recovered hash retried
        $document = $serviceRequest->issuedDocuments()
            ->whereNull('revoked_at')
            ->where(function (Builder $query) {
                $query
                    ->whereDoesntHave('blockchainRecord', fn (Builder $record) => $record->whereNotNull('recorded_at'))
                    ->orWhereHas('blockchainRecord', fn (Builder $record) => $record
                        ->whereNotNull('recorded_at')
                        ->whereNull('tx_hash'));
            })
            ->latest('version')
            ->first();

        if (! $document) {
            app(AuditLogger::class)->log('contract_operation_failed', $serviceRequest, newValues: [
                'operation' => 'retry', 'network' => config('blockchain.network'), 'contract' => config('blockchain.contract'),
                'result' => 'No eligible document.',
            ]);

            return $this->back($serviceRequest, 'error', 'This permit is already recorded on the blockchain, or has no active document.');
        }

        app(AuditLogger::class)->log('permit_blockchain_retry', $document, newValues: [
            'network' => $document->blockchainRecord?->anchorNetwork() ?? config('blockchain.network'),
            'contract' => $document->blockchainRecord?->contract ?? config('blockchain.contract'),
            'transaction' => $document->blockchainRecord?->tx_hash, 'result' => 'requested',
        ]);
        $dispatched = $this->recordOnBlockchain($document);
        if (! $dispatched) {
            $record = $document->fresh()->blockchainRecord;
            app(AuditLogger::class)->log('contract_operation_failed', $document, newValues: [
                'operation' => 'retry', 'network' => $record?->anchorNetwork() ?? config('blockchain.network'),
                'contract' => $record?->contract ?? config('blockchain.contract'), 'transaction' => $record?->tx_hash,
                'result' => 'Dispatch or processing failed.',
            ]);

            return $this->back($serviceRequest, 'error', 'Recording could not be completed. Check the transaction status.');
        }

        // With a real queue the job has not run yet, so we cannot know the result
        if (config('queue.default') !== 'sync') {
            return $this->back($serviceRequest, 'registry_notice', 'Recording requested. Refresh this page to see the result.');
        }

        $record = $document->fresh()->blockchainRecord;

        if (! $record?->recorded_at) {
            return $this->back($serviceRequest, 'error', 'The blockchain recording failed again. Please try again later.');
        }

        if (blank($record->tx_hash)) {
            return $this->back(
                $serviceRequest,
                'error',
                'The permit is valid on the blockchain, but its transaction hash could not be recovered. Please retry or backfill it.'
            );
        }

        return $this->back($serviceRequest, 'success', 'The permit is now recorded on the blockchain.');
    }

    public function reject(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $rejected = $this->decide($serviceRequest, [
            'status' => ServiceRequest::REJECTED,
            'rejection_reason' => $data['rejection_reason'],
        ]);

        if ($rejected instanceof ValidationException) {
            throw $rejected;
        }

        if (! $rejected) {
            return $this->back($serviceRequest, 'error', 'This application is no longer assigned to you for review or has already received a decision. Refresh to see its current status.');
        }

        $this->notify($rejected, new ServiceRequestRejected($rejected));

        $rejected->ticket?->postSystemMessage('Your request was rejected. Reason: '.$data['rejection_reason'], close: true);

        return $this->back($serviceRequest, 'success', 'The application was rejected.');
    }

    public function updatePrintLimit(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $request->validate([
            'print_limit' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        if ($serviceRequest->status !== ServiceRequest::APPROVED) {
            return $this->back($serviceRequest, 'error', 'Only approved applications can have their print limit changed.');
        }

        if ($data['print_limit'] < $serviceRequest->print_count) {
            return redirect()
                ->route('admin.permits.show', $serviceRequest)
                ->withErrors([
                    'print_limit' => "The print limit cannot be lower than the {$serviceRequest->print_count} prints already used.",
                ]);
        }

        $serviceRequest->forceFill(['print_limit' => $data['print_limit']])->save();

        return $this->back($serviceRequest, 'success', 'The permit print limit was updated.');
    }

    /** The "valid until" date chosen by staff: required, in the future, valid through the end of that day. */
    private function validatedExpiry(Request $request): Carbon
    {
        $data = $request->validate([
            'expires_at' => [
                'required',
                'date',
                'after:today',
                'before_or_equal:'.now()->addYears(5)->toDateString(),
            ],
        ]);

        return Carbon::parse($data['expires_at'], config('app.timezone'))->endOfDay();
    }

    /** Locks the row and applies the decision only for its assigned reviewer or an administrator. */
    private function decide(ServiceRequest $serviceRequest, array $attributes): ServiceRequest|ValidationException|null
    {
        $actor = auth()->user();

        return DB::transaction(function () use ($serviceRequest, $attributes, $actor) {
            $locked = ServiceRequest::whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ServiceRequest::PROCESSING ||
                ((int) $locked->processed_by !== (int) $actor->id && ! $actor->isAdmin())) {
                return null;
            }

            if (($attributes['status'] ?? null) === ServiceRequest::REJECTED && $locked->paymentBlocksClosure()) {
                // Commit the denied action to the audit log before returning the form error.
                app(AuditLogger::class)->log('payment.rejection_blocked', $locked->latestPayment, [], ['result' => 'failed']);

                return ValidationException::withMessages([
                    'rejection_reason' => 'Resolve the pending payment or refund the paid fee before rejecting this application.',
                ]);
            }

            $locked->update($attributes);

            return $locked->fresh();
        });
    }

    // A failed notification must not break the action
    private function notify(ServiceRequest $serviceRequest, Notification $notification): void
    {
        try {
            $serviceRequest->user?->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // Record a pending or known paused result before queuing the blockchain write.
    private function recordOnBlockchain(IssuedDocument $document, bool $contractIsPaused = false): bool
    {
        try {
            BlockchainRecord::firstOrCreate(
                ['issued_document_id' => $document->id],
                [
                    'network' => config('blockchain.network'),
                    'contract' => config('blockchain.contract'),
                    'error' => $contractIsPaused ? 'Blockchain issue failed: ContractPaused' : null,
                ]
            );

        } catch (Throwable $e) {
            report($e);

            return false;
        }

        if ($contractIsPaused) {
            return false;
        }

        try {
            RecordPermitOnBlockchain::dispatch($document->id)->afterCommit();
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    private function revokeOnBlockchain(IssuedDocument $document): void
    {
        try {
            RevokePermitOnBlockchain::dispatch($document->id)->afterCommit();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function back(ServiceRequest $serviceRequest, string $type, string $message): RedirectResponse
    {
        return redirect()->route('admin.permits.show', $serviceRequest)->with($type, $message);
    }
}
