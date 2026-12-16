<?php

namespace App\Http\Controllers\Admin;

use App\Exports\DocumentAuthenticationExport;
use App\Http\Controllers\Controller;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Services\IssuedPdfPreview;
use App\Support\AdminTableQuery;
use App\Support\CacheVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/** Lists the documents issued after a request is approved. */
class DocumentAuthenticationController extends Controller
{
    public function record(Request $request, IssuedDocument $document): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('documents.authenticate') || $user->hasPermission('permits.release') || $user->hasPermission('permits.print'), 403);

        return redirect()->route('admin.document-authentication.index', ['document' => $document->id]);
    }

    public function show(IssuedDocument $document): Response
    {
        $pdf = $this->verifiedPdf($document);
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $document->document_number);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}-v{$document->version}.pdf\"",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function verifiedPdf(IssuedDocument $document): string
    {
        abort_unless($document->serviceRequest->paymentCleared(), 403);
        abort_if(blank($document->file_path), 404);

        $disk = Storage::disk($document->disk);
        abort_unless($disk->exists($document->file_path), 404);
        $pdf = $disk->get($document->file_path);
        abort_if($pdf === null, 404);
        abort_unless(hash_equals((string) $document->file_hash, hash('sha256', $pdf)), 409, 'The document failed its integrity check.');

        return $pdf;
    }

    public function index(Request $request, DocumentAuthenticationExport $export, IssuedPdfPreview $preview): View
    {
        $user = $request->user();
        $canViewDocuments = $user->hasPermission('documents.authenticate');
        $canRelease = $user->hasPermission('permits.release');
        $canPrint = $user->hasPermission('permits.print');
        abort_unless($canViewDocuments || ($request->filled('document') && ($canRelease || $canPrint)), 403);

        $document = $request->filled('document')
            ? IssuedDocument::query()->with(['serviceRequest', 'blockchainRecord', 'releaser'])
                ->findOrFail($request->validate(['document' => ['required', 'integer']])['document'])
            : null;
        $fullPage = ! $canViewDocuments || AdminTableQuery::fullPage($request);
        if (! $fullPage) {
            AdminTableQuery::filters($request);
        }
        $data = ['fullPage' => $fullPage, 'canViewDocuments' => $canViewDocuments];

        if ($fullPage) {
            $data['tableData'] = $this->tableData($request, $export, $canViewDocuments ? null : $document);
            if ($canViewDocuments) {
                $data['statsData'] = $this->statsData();
            }
        }

        if ($document) {
            $permit = $document->serviceRequest;
            $isActiveConfirmed = $permit->paymentCleared() && $permit->status === ServiceRequest::APPROVED
                && $document->revoked_at === null
                && $document->blockchainRecord?->issuanceState() === 'confirmed'
                && $permit->issuedDocuments()->whereNull('revoked_at')->latest('version')->value('id') === $document->id;
            $canPrintSelected = $canPrint && $isActiveConfirmed && $document->qr_code_generated_at !== null
                && ! $document->isExpired();
            $pages = [];
            if (($canViewDocuments && $permit->paymentCleared()) || $canPrintSelected) {
                try {
                    $pages = $preview->render($this->verifiedPdf($document));
                } catch (NotFoundHttpException) {
                    // The modal still shows the record and the unavailable-preview message.
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            $data += [
                'selectedDocument' => $document,
                'canViewPermit' => $user->hasPermission('permits.review'),
                'canRecordRelease' => $canRelease && $isActiveConfirmed && ! $document->release_method,
                'canPrintSelected' => $canPrintSelected,
                'canPreview' => ($canViewDocuments && $permit->paymentCleared()) || $canPrintSelected,
                'pages' => $pages,
            ];
        }

        return view('admin.document-authentication.index', $data);
    }

    public function sectionStats(): View
    {
        return view('admin.document-authentication.partials.stats', $this->statsData());
    }

    private function statsData(): array
    {
        return CacheVersion::remember('admin.document-authentication', 'admin.document-authentication.stats', 60, function (): array {
            $open = ServiceRequest::query()->whereIn('status', [ServiceRequest::PENDING, ServiceRequest::PROCESSING]);
            $active = IssuedDocument::query()->whereNull('revoked_at');

            $toDate = fn ($value) => $value ? Carbon::parse($value) : null;

            return [
                'submitted' => ServiceRequest::count(),
                'pending' => (clone $open)->count(),
                'authenticated' => (clone $active)->count(),
                'submittedLatest' => $toDate(ServiceRequest::max('created_at')),
                'pendingLatest' => $toDate((clone $open)->min('created_at')),
                'authenticatedLatest' => $toDate((clone $active)->max('issued_at')),
            ];
        });
    }

    public function sectionTable(Request $request, DocumentAuthenticationExport $export): View
    {
        return view('admin.document-authentication.partials.table', $this->tableData($request, $export));
    }

    private function tableData(Request $request, DocumentAuthenticationExport $export, ?IssuedDocument $onlyDocument = null): array
    {
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        $status = $request->query('document-authentication_status');

        $from = match ($request->query('document-authentication_date')) {
            'today' => now()->startOfDay(),
            '7days' => now()->subDays(6)->startOfDay(),
            '30days' => now()->subDays(29)->startOfDay(),
            'year' => now()->startOfYear(),
            default => null,
        };

        $filters = AdminTableQuery::filters($request);
        $search = AdminTableQuery::search($request);
        $query = $export->query($request)
            ->when($onlyDocument, fn ($query) => $query->whereKey($onlyDocument->id))
            ->when($status === 'active', fn ($query) => $query->whereNull('revoked_at'))
            ->when($status === 'replaced', fn ($query) => $query->whereNotNull('revoked_at'))
            ->when($from && ! isset($filters['from']) && ! isset($filters['to']), fn ($query) => $query->where('issued_at', '>=', $from))
            ->when($search !== '', fn ($query) => $query->where(function ($match) use ($search): void {
                AdminTableQuery::matches($match, $search, ['document_number']);
                $match->orWhereHas('serviceRequest', fn ($permit) => AdminTableQuery::matches($permit, $search, ['applicant_name', 'permit_number', 'reference_number']));
            }));
        AdminTableQuery::dates($query, $filters, 'issued_at');
        $documents = AdminTableQuery::order($query, $filters, 'issued_at')->paginate($perPage)
            ->setPath(route('admin.document-authentication.index'))->appends($request->except('document'));

        return [
            'documents' => $documents,
            'totalDocuments' => $onlyDocument ? $documents->total() : IssuedDocument::count(),
            'canViewDocumentPdf' => $onlyDocument === null,
            'legacyDate' => $from?->toDateString(),
        ];
    }
}
