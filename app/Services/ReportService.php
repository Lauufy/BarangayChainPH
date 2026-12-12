<?php

namespace App\Services;

use App\Models\BlockchainRecord;
use App\Models\IdentityVerification;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\VerificationLog;
use App\Support\AdminTableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   requests: array{total: int, approved_rate: float, average_processing_hours: ?float},
     *   citizens: array{verified: int, pending: int},
     *   documents: array{issued: int, verification_attempts: int, valid: int, valid_rate: float, revoked: int, without_verification: int},
     *   blockchain: array{total: int, confirmed: int, failed: int, pending: int, revoked: int}
     * }
     */
    public function pulse(array $filters): array
    {
        $requestStats = $this->requestQuery($filters)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS approved',
                [ServiceRequest::APPROVED]
            )
            ->selectRaw(
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS decisions',
                [ServiceRequest::APPROVED, ServiceRequest::REJECTED]
            )
            ->selectRaw(
                'AVG(CASE WHEN status IN (?, ?) AND processed_at IS NOT NULL AND processed_at >= created_at THEN '.$this->durationExpression('created_at', 'processed_at').' ELSE NULL END) AS average_processing_hours',
                [ServiceRequest::APPROVED, ServiceRequest::REJECTED]
            )
            ->first();
        $approved = (int) ($requestStats->approved ?? 0);
        $decisions = (int) ($requestStats->decisions ?? 0);
        $averageProcessingHours = $requestStats->average_processing_hours;

        $latestIdentityIds = IdentityVerification::query()
            ->selectRaw('MAX(id)')
            ->groupBy('user_id');
        $identityStats = IdentityVerification::query()
            ->whereIn('id', $latestIdentityIds)
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS verified, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS pending',
                [IdentityVerification::VERIFIED, IdentityVerification::PENDING]
            )
            ->first();

        $issuedDocuments = $this->issuedDocuments($filters);
        $verificationLogs = VerificationLog::query()
            ->whereBetween('created_at', [
                $this->from($filters)->startOfDay(),
                $this->to($filters)->endOfDay(),
            ])
            ->when(
                $this->permitType($filters) !== null,
                fn (Builder $query) => $query->whereHas(
                    'serviceRequest',
                    fn (Builder $request) => $request->where('service_type', $this->permitType($filters))
                )
            );
        $documentStats = DB::query()
            ->selectSub((clone $issuedDocuments)->selectRaw('COUNT(*)'), 'issued')
            ->selectSub(
                (clone $verificationLogs)->where('result', 'valid')->selectRaw('COUNT(*)'),
                'valid'
            )
            ->selectSub((clone $verificationLogs)->selectRaw('COUNT(*)'), 'verification_attempts')
            ->selectSub(
                IssuedDocument::query()
                    ->whereNotNull('revoked_at')
                    ->whereBetween('revoked_at', [
                        $this->from($filters)->startOfDay(),
                        $this->to($filters)->endOfDay(),
                    ])
                    ->whereHas(
                        'serviceRequest',
                        fn (Builder $request) => $request->when(
                            $this->permitType($filters) !== null,
                            fn (Builder $builder) => $builder->where('service_type', $this->permitType($filters))
                        )
                    )
                    ->selectRaw('COUNT(*)'),
                'revoked'
            )
            ->selectSub(
                (clone $issuedDocuments)
                    ->whereNotExists(fn ($query) => $query
                        ->selectRaw('1')
                        ->from('verification_logs')
                        ->whereColumn('verification_logs.service_request_id', 'issued_documents.service_request_id'))
                    ->selectRaw('COUNT(*)'),
                'without_verification'
            )
            ->first();

        $blockchainStats = $this->filteredBlockchainRecords($filters)
            ->selectRaw('SUM(CASE WHEN revoked_at IS NOT NULL THEN 1 ELSE 0 END) AS revoked')
            ->selectRaw('SUM(CASE WHEN error IS NOT NULL AND revoked_at IS NULL THEN 1 ELSE 0 END) AS failed')
            ->selectRaw('SUM(CASE WHEN recorded_at IS NULL AND error IS NULL AND revoked_at IS NULL THEN 1 ELSE 0 END) AS pending')
            ->selectRaw('SUM(CASE WHEN recorded_at IS NOT NULL AND error IS NULL AND revoked_at IS NULL THEN 1 ELSE 0 END) AS confirmed')
            ->first();
        $blockchain = [
            'confirmed' => (int) ($blockchainStats->confirmed ?? 0),
            'failed' => (int) ($blockchainStats->failed ?? 0),
            'pending' => (int) ($blockchainStats->pending ?? 0),
            'revoked' => (int) ($blockchainStats->revoked ?? 0),
        ];
        $verificationAttempts = (int) ($documentStats->verification_attempts ?? 0);
        $valid = (int) ($documentStats->valid ?? 0);

        return [
            'requests' => [
                'total' => (int) ($requestStats->total ?? 0),
                'approved_rate' => $decisions === 0 ? 0.0 : round(($approved / $decisions) * 100, 1),
                'average_processing_hours' => $averageProcessingHours === null
                    ? null
                    : round((float) $averageProcessingHours, 2),
            ],
            'citizens' => [
                'verified' => (int) ($identityStats->verified ?? 0),
                'pending' => (int) ($identityStats->pending ?? 0),
            ],
            'documents' => [
                'issued' => (int) ($documentStats->issued ?? 0),
                'verification_attempts' => $verificationAttempts,
                'valid' => $valid,
                'valid_rate' => $verificationAttempts === 0 ? 0.0 : round(($valid / $verificationAttempts) * 100, 1),
                'revoked' => (int) ($documentStats->revoked ?? 0),
                'without_verification' => (int) ($documentStats->without_verification ?? 0),
            ],
            'blockchain' => [
                'total' => array_sum($blockchain),
                ...$blockchain,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   total: int,
     *   pending: int,
     *   resubmission_required: int,
     *   processing: int,
     *   in_progress: int,
     *   approved: int,
     *   rejected: int,
     *   cancelled: int,
     *   approval_rate: float,
     *   rejection_rate: float,
     *   decisions: int,
     *   average_processing_hours: ?float,
     *   overdue: int,
     *   oldest_pending: array{age_days: int, reference: string}|null
     * }
     */
    public function summary(array $filters): array
    {
        $counts = $this->requestQuery($filters)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $approved = (int) ($counts[ServiceRequest::APPROVED] ?? 0);
        $rejected = (int) ($counts[ServiceRequest::REJECTED] ?? 0);
        $decisions = $approved + $rejected;
        $backlogDays = (int) config('reports.thresholds.backlog_days');
        $oldestPending = $this->requestQuery($filters)
            ->where('status', ServiceRequest::PENDING)
            ->orderBy('created_at')
            ->select(['reference_number', 'created_at'])
            ->first();

        return [
            'total' => (int) $counts->sum(),
            'pending' => (int) ($counts[ServiceRequest::PENDING] ?? 0),
            'resubmission_required' => (int) ($counts[ServiceRequest::RESUBMISSION_REQUIRED] ?? 0),
            'processing' => (int) ($counts[ServiceRequest::PROCESSING] ?? 0),
            'in_progress' => (int) ($counts[ServiceRequest::PENDING] ?? 0)
                + (int) ($counts[ServiceRequest::PROCESSING] ?? 0),
            'approved' => $approved,
            'rejected' => $rejected,
            'cancelled' => (int) ($counts[ServiceRequest::CANCELLED] ?? 0),
            'approval_rate' => $decisions === 0 ? 0.0 : round(($approved / $decisions) * 100, 1),
            'rejection_rate' => $decisions === 0 ? 0.0 : round(($rejected / $decisions) * 100, 1),
            'decisions' => $decisions,
            'average_processing_hours' => $this->averageProcessingHours($filters),
            'overdue' => $this->requestQuery($filters)
                ->whereIn('status', [ServiceRequest::PENDING, ServiceRequest::PROCESSING])
                ->where('created_at', '<', now()->subDays($backlogDays))
                ->count(),
            'oldest_pending' => $oldestPending === null
                ? null
                : [
                    'age_days' => (int) floor(Carbon::parse($oldestPending->created_at)->diffInSeconds(now()) / 86400),
                    'reference' => $oldestPending->reference_number,
                ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{type: string, label: string, value: int}>
     */
    public function byPermitType(array $filters): array
    {
        $counts = $this->requestQuery($filters)
            ->selectRaw('service_type, COUNT(*) AS aggregate')
            ->groupBy('service_type')
            ->pluck('aggregate', 'service_type');
        $titles = $this->documentTypeTitles();

        foreach ($counts->keys() as $type) {
            $titles[$type] ??= $type;
        }

        return collect($titles)->map(fn (string $title, string $type) => [
            'type' => $type,
            'label' => $title,
            'value' => (int) ($counts[$type] ?? 0),
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{type: string, label: string, hours: float}>
     */
    public function processingByPermitType(array $filters): array
    {
        $duration = $this->durationExpression('created_at', 'processed_at');
        $averages = $this->requestQuery($filters)
            ->whereIn('status', [ServiceRequest::APPROVED, ServiceRequest::REJECTED])
            ->whereNotNull('processed_at')
            ->whereColumn('processed_at', '>=', 'created_at')
            ->select('service_type')
            ->selectRaw("AVG({$duration}) AS average_hours")
            ->groupBy('service_type')
            ->orderByDesc('average_hours')
            ->get();
        $titles = $this->documentTypeTitles();

        return $averages->map(fn ($row): array => [
            'type' => $row->service_type,
            'label' => $titles[$row->service_type] ?? $row->service_type,
            'hours' => round((float) $row->average_hours, 2),
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{type: string, label: string, value: int}>
     */
    public function byDocumentType(array $filters): array
    {
        return $this->byPermitType($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   granularity: string,
     *   labels: list<string>,
     *   total: list<int>,
     *   in_progress: list<int>,
     *   approved: list<int>,
     *   average_processing_hours: list<?float>
     * }
     */
    public function trends(array $filters): array
    {
        $buckets = $this->emptyTrendBuckets($filters);
        $granularity = $filters['grouping'] ?? 'daily';
        $period = $this->periodExpression('created_at', $granularity);
        $duration = $this->durationExpression('created_at', 'processed_at');
        $aggregates = $this->requestQuery($filters)
            ->selectRaw("{$period} AS period")
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw(
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS in_progress',
                [ServiceRequest::PENDING, ServiceRequest::PROCESSING]
            )
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS approved',
                [ServiceRequest::APPROVED]
            )
            ->selectRaw(
                "AVG(CASE WHEN status IN (?, ?) AND processed_at IS NOT NULL AND processed_at >= created_at THEN {$duration} ELSE NULL END) AS average_processing_hours",
                [ServiceRequest::APPROVED, ServiceRequest::REJECTED]
            )
            ->groupBy('period')
            ->get()
            ->keyBy('period');

        foreach ($buckets as $key => &$bucket) {
            $aggregate = $aggregates->get($key);

            if ($aggregate === null) {
                continue;
            }

            $bucket['total'] = (int) $aggregate->total;
            $bucket['in_progress'] = (int) $aggregate->in_progress;
            $bucket['approved'] = (int) $aggregate->approved;
            $bucket['processing_hours_average'] = $aggregate->average_processing_hours === null
                ? null
                : round((float) $aggregate->average_processing_hours, 2);
        }
        unset($bucket);

        $values = array_values($buckets);

        return [
            'granularity' => $granularity,
            'labels' => array_column($values, 'label'),
            'total' => array_column($values, 'total'),
            'in_progress' => array_column($values, 'in_progress'),
            'approved' => array_column($values, 'approved'),
            'average_processing_hours' => array_column($values, 'processing_hours_average'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{granularity: string, labels: list<string>, values: list<int>}
     */
    public function byPeriod(array $filters): array
    {
        $trends = $this->trends($filters);

        return [
            'granularity' => $trends['granularity'],
            'labels' => $trends['labels'],
            'values' => $trends['total'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function previousPeriodFilters(array $filters): array
    {
        $start = $this->from($filters)->startOfDay();
        $days = (int) $start->diffInDays($this->to($filters)->startOfDay()) + 1;
        $previousStart = $start->copy()->subDays($days);

        return [
            ...$filters,
            'from' => $previousStart,
            'to' => $previousStart->copy()->addDays($days - 1)->endOfDay(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   total: int,
     *   verified: int,
     *   pending: int,
     *   rejected: int,
     *   unverified: int,
     *   approval_rate: float,
     *   rejection_rate: float,
     *   review_count: int,
     *   approved_reviews: int,
     *   rejected_reviews: int,
     *   review_period_label: string
     * }
     */
    public function citizenVerification(array $filters): array
    {
        $totalCitizens = User::query()->where('role', 'citizen')->count();
        $latestIds = IdentityVerification::query()
            ->selectRaw('MAX(id)')
            ->groupBy('user_id');
        $identityCounts = IdentityVerification::query()
            ->whereIn('id', $latestIds)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $verified = (int) ($identityCounts[IdentityVerification::VERIFIED] ?? 0);
        $pending = (int) ($identityCounts[IdentityVerification::PENDING] ?? 0);
        $rejected = (int) ($identityCounts[IdentityVerification::REJECTED] ?? 0);

        $decisions = IdentityVerification::query()
            ->whereIn('status', [IdentityVerification::VERIFIED, IdentityVerification::REJECTED])
            ->whereNotNull('reviewed_at');
        $hasReviewTimestamps = (clone $decisions)->exists();
        $reviewPeriodLabel = 'All Time';

        if ($hasReviewTimestamps) {
            $decisions->whereBetween('reviewed_at', [
                $this->from($filters)->startOfDay(),
                $this->to($filters)->endOfDay(),
            ]);
            $reviewPeriodLabel = 'Selected period';
        }

        $reviewCounts = (clone $decisions)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $approvedReviews = (int) ($reviewCounts[IdentityVerification::VERIFIED] ?? 0);
        $rejectedReviews = (int) ($reviewCounts[IdentityVerification::REJECTED] ?? 0);
        $reviewCount = $approvedReviews + $rejectedReviews;

        return [
            'total' => $totalCitizens,
            'verified' => $verified,
            'pending' => $pending,
            'rejected' => $rejected,
            'unverified' => max(0, $totalCitizens - $verified - $pending - $rejected),
            'approval_rate' => $reviewCount === 0 ? 0.0 : round(($approvedReviews / $reviewCount) * 100, 1),
            'rejection_rate' => $reviewCount === 0 ? 0.0 : round(($rejectedReviews / $reviewCount) * 100, 1),
            'review_count' => $reviewCount,
            'approved_reviews' => $approvedReviews,
            'rejected_reviews' => $rejectedReviews,
            'review_period_label' => $reviewPeriodLabel,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{granularity: string, labels: list<string>, values: list<int>}
     */
    public function citizenRegistrationTrend(array $filters): array
    {
        $granularity = $filters['grouping'] ?? 'daily';
        $period = $this->periodExpression('created_at', $granularity);
        $aggregates = User::query()
            ->where('role', 'citizen')
            ->whereBetween('created_at', [
                $this->from($filters)->startOfDay(),
                $this->to($filters)->endOfDay(),
            ])
            ->selectRaw("{$period} AS period")
            ->selectRaw('COUNT(*) AS aggregate')
            ->groupBy('period')
            ->get()
            ->keyBy('period');
        $buckets = $this->emptyTrendBuckets($filters);

        foreach ($buckets as $key => &$bucket) {
            $bucket['total'] = (int) ($aggregates->get($key)->aggregate ?? 0);
        }
        unset($bucket);

        $values = array_values($buckets);

        return [
            'granularity' => $granularity,
            'labels' => array_column($values, 'label'),
            'values' => array_column($values, 'total'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   total: int,
     *   successful: int,
     *   failed: int,
     *   pending: int,
     *   revoked: int,
     *   recent: list<array{
     *     reference_number: string,
     *     document_type: string,
     *     status: string,
     *     transaction_hash: ?string,
     *     explorer_url: ?string,
     *     date: ?Carbon
     *   }>
     * }
     */
    public function blockchainTransactions(array $filters, bool $allRows = false): array
    {
        $query = $this->filteredBlockchainRecords($filters);
        $aggregates = (clone $query)
            ->selectRaw('SUM(CASE WHEN recorded_at IS NOT NULL AND error IS NULL AND revoked_at IS NULL THEN 1 ELSE 0 END) AS successful')
            ->selectRaw('SUM(CASE WHEN error IS NOT NULL AND revoked_at IS NULL THEN 1 ELSE 0 END) AS failed')
            ->selectRaw('SUM(CASE WHEN recorded_at IS NULL AND error IS NULL AND revoked_at IS NULL THEN 1 ELSE 0 END) AS pending')
            ->selectRaw('SUM(CASE WHEN revoked_at IS NOT NULL THEN 1 ELSE 0 END) AS revoked')
            ->first();
        $counts = [
            'successful' => (int) ($aggregates->successful ?? 0),
            'failed' => (int) ($aggregates->failed ?? 0),
            'pending' => (int) ($aggregates->pending ?? 0),
            'revoked' => (int) ($aggregates->revoked ?? 0),
        ];

        $records = (clone $query)->with(['issuedDocument.serviceRequest']);
        $date = 'COALESCE(blockchain_records.recorded_at, blockchain_records.created_at)';
        $tableFilters = ['from' => $filters['transactions_from'] ?? null, 'to' => $filters['transactions_to'] ?? null] + $filters;
        if (! $allRows) {
            AdminTableQuery::dates($records, $tableFilters, $date);
        }
        $tableTotal = ! $allRows && (isset($tableFilters['from']) || isset($tableFilters['to']))
            ? (clone $records)->count()
            : array_sum($counts);
        $transactions = $allRows
            ? $records->lazyByIdDesc(250)
            : AdminTableQuery::order($records, $tableFilters, $date, 'blockchain_records.id')->limit(5)->get();
        $rows = $transactions->map(function (BlockchainRecord $record) use ($allRows): array {
            $request = $record->issuedDocument?->serviceRequest;
            $status = match (true) {
                $record->revoked_at !== null => 'Revoked',
                $record->error !== null => 'Failed',
                $record->recorded_at === null => 'Pending',
                default => 'Successful',
            };
            $hash = $record->revoke_tx_hash ?? $record->tx_hash;
            $explorerUrl = $record->transactionUrl($hash);

            return [
                'reference_number' => $request?->reference_number ?? 'Unavailable',
                'document_type' => $request?->serviceTitle() ?? 'Unavailable',
                'status' => $status,
                'transaction_hash' => $allRows ? $hash : $this->truncateHash($hash),
                'explorer_url' => $explorerUrl,
                'date' => $record->recorded_at ?? $record->created_at,
            ];
        });

        return [
            'total' => array_sum($counts),
            ...$counts,
            'table_total' => $tableTotal,
            'recent' => $allRows ? $rows : $rows->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{granularity: string, labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    public function blockchainActivityTrend(array $filters): array
    {
        $granularity = $filters['grouping'] ?? 'daily';
        $period = $this->periodExpression('blockchain_records.created_at', $granularity);
        $aggregates = $this->filteredBlockchainRecords($filters)
            ->selectRaw("{$period} AS period")
            ->selectRaw('SUM(CASE WHEN recorded_at IS NOT NULL AND error IS NULL AND revoked_at IS NULL THEN 1 ELSE 0 END) AS successful')
            ->selectRaw('SUM(CASE WHEN error IS NOT NULL AND revoked_at IS NULL THEN 1 ELSE 0 END) AS failed')
            ->selectRaw('SUM(CASE WHEN recorded_at IS NULL AND error IS NULL AND revoked_at IS NULL THEN 1 ELSE 0 END) AS pending')
            ->selectRaw('SUM(CASE WHEN revoked_at IS NOT NULL THEN 1 ELSE 0 END) AS revoked')
            ->groupBy('period')
            ->get()
            ->keyBy('period');
        $buckets = [];
        $periodBuckets = $this->emptyTrendBuckets($filters);

        foreach (array_keys($periodBuckets) as $key) {
            $aggregate = $aggregates->get($key);
            $buckets[$key] = [
                'successful' => (int) ($aggregate->successful ?? 0),
                'failed' => (int) ($aggregate->failed ?? 0),
                'pending' => (int) ($aggregate->pending ?? 0),
                'revoked' => (int) ($aggregate->revoked ?? 0),
            ];
        }

        $labels = array_column(array_values($periodBuckets), 'label');
        $values = array_values($buckets);

        return [
            'granularity' => $granularity,
            'labels' => $labels,
            'datasets' => [
                ['label' => 'Successful', 'data' => array_column($values, 'successful')],
                ['label' => 'Failed', 'data' => array_column($values, 'failed')],
                ['label' => 'Pending', 'data' => array_column($values, 'pending')],
                ['label' => 'Revoked', 'data' => array_column($values, 'revoked')],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   documents_issued: int,
     *   verification_attempts: int,
     *   valid: int,
     *   invalid: int,
     *   revoked: int,
     *   other: int,
     *   valid_rate: float,
     *   documents_revoked: int,
     *   without_verification: int,
     *   latest_results: array<string, int>
     * }
     */
    public function documentVerification(array $filters): array
    {
        $documents = $this->issuedDocuments($filters);
        $logs = VerificationLog::query()
            ->whereBetween('created_at', [
                $this->from($filters)->startOfDay(),
                $this->to($filters)->endOfDay(),
            ])
            ->when(
                $this->permitType($filters) !== null,
                fn (Builder $query) => $query->whereHas(
                    'serviceRequest',
                    fn (Builder $request) => $request->where('service_type', $this->permitType($filters))
                )
            );
        $resultCounts = (clone $logs)
            ->selectRaw('result, COUNT(*) AS aggregate')
            ->groupBy('result')
            ->pluck('aggregate', 'result');
        $valid = (int) ($resultCounts['valid'] ?? 0);
        $invalid = (int) ($resultCounts['invalid'] ?? 0);
        $revoked = (int) ($resultCounts['revoked'] ?? 0);
        $attempts = (int) $resultCounts->sum();
        $serviceRequestIds = (clone $documents)->select('service_request_id')->distinct();
        $latestLogIds = VerificationLog::query()
            ->whereNotNull('service_request_id')
            ->whereIn('service_request_id', $serviceRequestIds)
            ->selectRaw('MAX(id)')
            ->groupBy('service_request_id');
        $latestResults = VerificationLog::query()
            ->whereIn('id', $latestLogIds)
            ->selectRaw('result, COUNT(*) AS aggregate')
            ->groupBy('result')
            ->pluck('aggregate', 'result');
        $latestResultCounts = [
            'valid' => (int) ($latestResults['valid'] ?? 0),
            'invalid' => (int) ($latestResults['invalid'] ?? 0),
            'revoked' => (int) ($latestResults['revoked'] ?? 0),
            'pending' => (int) ($latestResults['pending'] ?? 0),
            'unavailable' => (int) ($latestResults['unavailable'] ?? 0),
            'not_found' => (int) ($latestResults['not_found'] ?? 0),
        ];

        return [
            'documents_issued' => (clone $documents)->count(),
            'verification_attempts' => $attempts,
            'valid' => $valid,
            'invalid' => $invalid,
            'revoked' => $revoked,
            'other' => max(0, $attempts - $valid - $invalid - $revoked),
            'valid_rate' => $attempts === 0 ? 0.0 : round(($valid / $attempts) * 100, 1),
            'documents_revoked' => IssuedDocument::query()
                ->whereNotNull('revoked_at')
                ->whereBetween('revoked_at', [
                    $this->from($filters)->startOfDay(),
                    $this->to($filters)->endOfDay(),
                ])
                ->whereHas(
                    'serviceRequest',
                    fn (Builder $request) => $request->when(
                        $this->permitType($filters) !== null,
                        fn (Builder $builder) => $builder->where('service_type', $this->permitType($filters))
                    )
                )
                ->count(),
            'without_verification' => (clone $documents)
                ->whereNotExists(fn ($query) => $query
                    ->selectRaw('1')
                    ->from('verification_logs')
                    ->whereColumn('verification_logs.service_request_id', 'issued_documents.service_request_id'))
                ->count(),
            'latest_results' => $latestResultCounts,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   staff: list<array{staff_name: string, processed: int, approved: int, rejected: int, average_processing_hours: ?float}>,
     *   unattributed: int,
     *   totals: array{processed: int, pending_workload: int, overdue: int, average_processing_hours: ?float},
     *   workload: array{labels: list<string>, values: list<int>}
     * }
     */
    public function staffPerformance(array $filters, bool $allRows = false): array
    {
        $decisions = $this->requestQuery($filters, 'processed_at')
            ->whereIn('service_requests.status', [ServiceRequest::APPROVED, ServiceRequest::REJECTED]);
        $duration = $this->durationExpression('service_requests.created_at', 'service_requests.processed_at');
        $staff = (clone $decisions)
            ->join('users as processors', 'processors.id', '=', 'service_requests.processed_by')
            ->whereNotNull('service_requests.processed_by')
            ->select('service_requests.processed_by', 'processors.name')
            ->selectRaw('COUNT(*) AS processed_count')
            ->selectRaw('SUM(CASE WHEN service_requests.status = ? THEN 1 ELSE 0 END) AS approved_count', [ServiceRequest::APPROVED])
            ->selectRaw('SUM(CASE WHEN service_requests.status = ? THEN 1 ELSE 0 END) AS rejected_count', [ServiceRequest::REJECTED])
            ->selectRaw(
                "AVG(CASE WHEN service_requests.created_at IS NOT NULL AND service_requests.processed_at IS NOT NULL AND service_requests.processed_at >= service_requests.created_at THEN {$duration} ELSE NULL END) AS average_processing_hours"
            )
            ->groupBy('service_requests.processed_by', 'processors.name')
            ->orderByDesc('processed_count')
            ->orderBy('service_requests.processed_by')
            ->when(! $allRows, fn ($query) => $query->limit(10))
            ->get();
        $staffRows = $staff->map(function ($row): array {
            return [
                'staff_name' => $row->name,
                'processed' => (int) $row->processed_count,
                'approved' => (int) $row->approved_count,
                'rejected' => (int) $row->rejected_count,
                'average_processing_hours' => $row->average_processing_hours === null
                    ? null
                    : round((float) $row->average_processing_hours, 2),
            ];
        })->all();
        $unattributed = $decisions
            ->whereNull('processed_by')
            ->count();
        $requestTotals = $this->requestQuery($filters)
            ->selectRaw(
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS processed',
                [ServiceRequest::APPROVED, ServiceRequest::REJECTED]
            )
            ->selectRaw(
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS pending_workload',
                [ServiceRequest::PENDING, ServiceRequest::PROCESSING]
            )
            ->selectRaw(
                "AVG(CASE WHEN status IN (?, ?) AND processed_at IS NOT NULL AND processed_at >= created_at THEN {$this->durationExpression('created_at', 'processed_at')} ELSE NULL END) AS average_processing_hours",
                [ServiceRequest::APPROVED, ServiceRequest::REJECTED]
            )
            ->first();
        $backlogDays = (int) config('reports.thresholds.backlog_days');
        $overdue = $this->requestQuery($filters)
            ->whereIn('status', [ServiceRequest::PENDING, ServiceRequest::PROCESSING])
            ->where('created_at', '<', now()->subDays($backlogDays))
            ->count();
        $workloadRows = $this->requestQuery($filters)
            ->whereIn('service_requests.status', [ServiceRequest::PENDING, ServiceRequest::PROCESSING])
            ->whereNotNull('service_requests.processed_by')
            ->join('users as processors', 'processors.id', '=', 'service_requests.processed_by')
            ->select('service_requests.processed_by', 'processors.name')
            ->selectRaw('COUNT(*) AS workload_count')
            ->groupBy('service_requests.processed_by', 'processors.name')
            ->orderByDesc('workload_count')
            ->orderBy('service_requests.processed_by')
            ->when(! $allRows, fn ($query) => $query->limit(10))
            ->get();
        $averageProcessingHours = $requestTotals->average_processing_hours;

        return [
            'staff' => $staffRows,
            'unattributed' => $unattributed,
            'totals' => [
                'processed' => (int) ($requestTotals->processed ?? 0),
                'pending_workload' => (int) ($requestTotals->pending_workload ?? 0),
                'overdue' => $overdue,
                'average_processing_hours' => $averageProcessingHours === null
                    ? null
                    : round((float) $averageProcessingHours, 2),
            ],
            'workload' => [
                'labels' => $workloadRows->pluck('name')->all(),
                'values' => $workloadRows->map(fn ($row): int => (int) $row->workload_count)->all(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{my_workload: int, awaiting_action: int, identity_reviews_in_queue: int, oldest_pending_age_days: ?int}
     */
    public function staffAccess(User $staff): array
    {
        $oldestPending = ServiceRequest::query()
            ->where('status', ServiceRequest::PENDING)
            ->min('created_at');

        return [
            'my_workload' => ServiceRequest::query()
                ->where('processed_by', $staff->id)
                ->whereBetween('created_at', [today()->subDays(29)->startOfDay(), today()->endOfDay()])
                ->count(),
            'awaiting_action' => ServiceRequest::query()
                ->whereIn('status', [ServiceRequest::PENDING, ServiceRequest::PROCESSING])
                ->count(),
            'identity_reviews_in_queue' => IdentityVerification::query()
                ->where('status', IdentityVerification::PENDING)
                ->count(),
            'oldest_pending_age_days' => $oldestPending === null
                ? null
                : (int) floor(Carbon::parse($oldestPending)->diffInSeconds(now()) / 86400),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{recorded: int, pending: int, failed: int}
     */
    public function blockchainActivity(array $filters): array
    {
        $transactions = $this->blockchainTransactions($filters);

        return [
            'recorded' => $transactions['successful'],
            'pending' => $transactions['pending'],
            'failed' => $transactions['failed'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function requestQuery(array $filters, string $dateColumn = 'created_at'): Builder
    {
        $query = ServiceRequest::query();

        if (isset($filters['from'], $filters['to'])) {
            $query->whereBetween('service_requests.'.$dateColumn, [
                $this->from($filters)->startOfDay(),
                $this->to($filters)->endOfDay(),
            ]);
        }

        $permitType = $this->permitType($filters);

        if ($permitType !== null) {
            $query->where('service_requests.service_type', $permitType);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{count: int, oldest_age_days: ?int}
     */
    public function backlogStats(int $olderThanDays, array $filters = []): array
    {
        $query = ServiceRequest::query()
            ->whereIn('status', [ServiceRequest::PENDING, ServiceRequest::PROCESSING])
            ->where('created_at', '<', now()->subDays($olderThanDays))
            ->when(
                $this->permitType($filters) !== null,
                fn (Builder $builder) => $builder->where('service_type', $this->permitType($filters))
            );
        $oldestCreatedAt = (clone $query)->min('created_at');

        return [
            'count' => (clone $query)->count(),
            'oldest_age_days' => $oldestCreatedAt === null
                ? null
                : (int) floor(Carbon::parse($oldestCreatedAt)->diffInSeconds(now()) / 86400),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function documentTypeTitles(): array
    {
        return collect(config('barangay_services.services', []))
            ->mapWithKeys(fn (array $service) => [$service['type'] => $service['title']])
            ->all();
    }

    private function averageProcessingHours(array $filters): ?float
    {
        $duration = $this->durationExpression('created_at', 'processed_at');
        $average = $this->requestQuery($filters)
            ->whereIn('status', [ServiceRequest::APPROVED, ServiceRequest::REJECTED])
            ->whereNotNull('processed_at')
            ->whereColumn('processed_at', '>=', 'created_at')
            ->selectRaw("AVG({$duration}) AS average_hours")
            ->value('average_hours');

        return $average === null ? null : round((float) $average, 2);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, array{label: string, total: int, in_progress: int, approved: int, processing_hours_average: ?float}>
     */
    private function emptyTrendBuckets(array $filters): array
    {
        $granularity = $filters['grouping'] ?? 'daily';
        $cursor = $this->from($filters)->startOfDay();
        $lastBucket = $this->to($filters)->startOfDay();
        $buckets = [];

        while ($cursor->lessThanOrEqualTo($lastBucket)) {
            $key = $this->periodKey($cursor, $granularity);
            $buckets[$key] = [
                'label' => match ($granularity) {
                    'monthly' => $cursor->format('M Y'),
                    'yearly' => $cursor->format('Y'),
                    default => $cursor->format('M j'),
                },
                'total' => 0,
                'in_progress' => 0,
                'approved' => 0,
                'processing_hours_average' => null,
            ];

            $cursor = match ($granularity) {
                'monthly' => $cursor->addMonthNoOverflow()->startOfMonth(),
                'yearly' => $cursor->addYear()->startOfYear(),
                default => $cursor->addDay(),
            };
        }

        return $buckets;
    }

    private function periodKey(Carbon $date, string $granularity): string
    {
        return match ($granularity) {
            'monthly' => $date->format('Y-m'),
            'yearly' => $date->format('Y'),
            default => $date->format('Y-m-d'),
        };
    }

    private function durationExpression(string $createdAt, string $processedAt): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => "ROUND(EXTRACT(EPOCH FROM ({$processedAt} - {$createdAt})) / 3600, 2)",
            'mysql', 'mariadb' => "ROUND(TIMESTAMPDIFF(SECOND, {$createdAt}, {$processedAt}) / 3600, 2)",
            'sqlite' => "ROUND((julianday({$processedAt}) - julianday({$createdAt})) * 24, 2)",
            default => throw new \LogicException('The report duration aggregate does not support this database driver.'),
        };
    }

    private function periodExpression(string $column, string $granularity): string
    {
        $format = match ($granularity) {
            'monthly' => ['pgsql' => 'YYYY-MM', 'mysql' => '%Y-%m', 'mariadb' => '%Y-%m', 'sqlite' => '%Y-%m'],
            'yearly' => ['pgsql' => 'YYYY', 'mysql' => '%Y', 'mariadb' => '%Y', 'sqlite' => '%Y'],
            default => ['pgsql' => 'YYYY-MM-DD', 'mysql' => '%Y-%m-%d', 'mariadb' => '%Y-%m-%d', 'sqlite' => '%Y-%m-%d'],
        };
        $driver = DB::connection()->getDriverName();

        return match ($driver) {
            'pgsql' => "TO_CHAR({$column}, '{$format['pgsql']}')",
            'mysql', 'mariadb' => "DATE_FORMAT({$column}, '{$format[$driver]}')",
            'sqlite' => "strftime('{$format['sqlite']}', {$column})",
            default => throw new \LogicException('The report period aggregate does not support this database driver.'),
        };
    }

    private function filteredBlockchainRecords(array $filters): Builder
    {
        return BlockchainRecord::query()
            ->whereBetween('created_at', [
                $this->from($filters)->startOfDay(),
                $this->to($filters)->endOfDay(),
            ])
            ->when(
                $this->permitType($filters) !== null,
                fn (Builder $query) => $query->whereHas(
                    'issuedDocument.serviceRequest',
                    fn (Builder $request) => $request->where('service_type', $this->permitType($filters))
                )
            );
    }

    private function issuedDocuments(array $filters): Builder
    {
        return IssuedDocument::query()
            ->whereBetween('issued_at', [
                $this->from($filters)->startOfDay(),
                $this->to($filters)->endOfDay(),
            ])
            ->whereHas(
                'serviceRequest',
                fn (Builder $request) => $request->when(
                    $this->permitType($filters) !== null,
                    fn (Builder $builder) => $builder->where('service_type', $this->permitType($filters))
                )
            );
    }

    private function permitType(array $filters): ?string
    {
        $permitType = $filters['permit_type'] ?? $filters['document_type'] ?? null;

        return filled($permitType) ? (string) $permitType : null;
    }

    private function truncateHash(?string $hash): ?string
    {
        if (blank($hash)) {
            return null;
        }

        return strlen($hash) <= 24
            ? $hash
            : substr($hash, 0, 12).'...'.substr($hash, -8);
    }

    private function from(array $filters): Carbon
    {
        return Carbon::parse($filters['from']);
    }

    private function to(array $filters): Carbon
    {
        return Carbon::parse($filters['to']);
    }
}
