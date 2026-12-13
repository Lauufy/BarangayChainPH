<?php

namespace App\Services;

use App\Models\ContractDeployment;
use App\Models\IdentityVerification;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\AdminTableQuery;
use App\Support\CacheVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardDataService
{
    private const STATS_TTL = 60;

    private const WORKLOAD_TTL = 30;

    private const CHARTS_TTL = 60;

    public function __construct(
        private ReportService $reports,
        private ReportFilters $reportFilters,
    ) {}

    public function stats(): array
    {
        $stats = CacheVersion::remember('admin.dashboard', 'admin.dashboard.stats', self::STATS_TTL, function (): array {
            return [
                'citizens' => $this->cardStats(
                    User::query()->where('role', 'citizen')
                ),
                'permits' => $this->cardStats(
                    ServiceRequest::query()->whereIn('status', [
                        ServiceRequest::PENDING,
                        ServiceRequest::PROCESSING,
                    ])
                ),
                'verifications' => $this->cardStats(
                    IdentityVerification::query()->where('status', IdentityVerification::PENDING),
                    'COALESCE(submitted_at, created_at)'
                ),
                'verified' => $this->cardStats(
                    IdentityVerification::query()->where('status', IdentityVerification::VERIFIED)
                ),
                'unrecorded_permits' => IssuedDocument::query()
                    ->whereNull('revoked_at')
                    ->whereDoesntHave(
                        'blockchainRecord',
                        fn ($query) => $query->whereNotNull('recorded_at')
                    )
                    ->count(),
            ];
        });

        // Do not cache permission-specific notices with the shared dashboard totals.
        if (auth()->user()?->hasPermission('contracts.view')) {
            $health = app(BlockchainHealthService::class);
            $warnings = $health->warnings(Cache::get('blockchain.info'), $health->processes());
            $active = ContractDeployment::active();
            if ($active) {
                $records = $health->records($active);
                if ($records['stalled']) {
                    $warnings[] = $records['stalled'].' overdue blockchain submission(s). Check confirmations before retrying.';
                }
                if ($records['attention']['failed']) {
                    $warnings[] = $records['attention']['failed'].' failed blockchain record(s) need review.';
                }
            }
            $stats['blockchain_warnings'] = $warnings;
        }

        return $stats;
    }

    public function workload(User $user): ?array
    {
        if (! $user->isStaff()) {
            return null;
        }

        return CacheVersion::remember(
            'admin.dashboard',
            "admin.dashboard.workload.{$user->getKey()}",
            self::WORKLOAD_TTL,
            fn (): array => $this->buildWorkload($user)
        );
    }

    public function charts(): array
    {
        return CacheVersion::remember('admin.dashboard', 'admin.dashboard.charts', self::CHARTS_TTL, function (): array {
            return [
                'participation' => $this->participation(),
                'request_status' => $this->requestStatus(),
            ];
        });
    }

    public function permitAnalytics(User $user): ?array
    {
        // The Service Requests report is available only to administrators.
        if (! $user->isAdmin()) {
            return null;
        }

        $filters = $this->reportFilters->toFilters($this->reportFilters->prepare([]));
        $from = $filters['from']->toDateString();
        $to = $filters['to']->toDateString();

        return CacheVersion::remember(
            'admin.dashboard',
            "admin.dashboard.permit-analytics-with-shares.{$from}.{$to}",
            self::CHARTS_TTL,
            function () use ($filters, $from, $to): array {
                $summary = $this->reports->summary($filters);
                $services = collect($this->reports->byPermitType($filters))->where('value', '>', 0);
                $total = $services->sum('value');
                $topServices = $services
                    ->sortBy([['value', 'desc'], ['label', 'asc']])
                    ->take(5)
                    ->values()
                    ->map(fn (array $service): array => $service + ['share' => round(100 * $service['value'] / $total, 1)])
                    ->all();

                return [
                    'approval_rate' => $summary['decisions'] > 0 ? $summary['approval_rate'] : null,
                    'average_processing_hours' => $summary['average_processing_hours'],
                    'top_services' => $topServices,
                    'from' => $from,
                    'to' => $to,
                ];
            }
        );
    }

    public function recentPermits(User $user, array $filters = []): ?Collection
    {
        if (! $user->hasPermission('permits.review')) {
            return null;
        }

        $query = ServiceRequest::query()
            ->select(['id', 'reference_number', 'service_type', 'status', 'created_at'])
            ->whereIn('status', [ServiceRequest::PENDING, ServiceRequest::PROCESSING, ServiceRequest::RESUBMISSION_REQUIRED]);
        AdminTableQuery::dates($query, $filters, 'created_at');

        return AdminTableQuery::order($query, $filters, 'created_at')
            ->limit(5)
            ->get();
    }

    private function buildWorkload(User $user): array
    {
        $canReviewPermits = $user->hasPermission('permits.review');
        $canReviewIdentity = $user->hasPermission('identity.review');

        $requestQuery = ServiceRequest::query()
            ->whereIn('status', [ServiceRequest::PENDING, ServiceRequest::PROCESSING]);
        $identityQuery = IdentityVerification::query()
            ->where('status', IdentityVerification::PENDING);

        $oldestRequest = $canReviewPermits
            ? (clone $requestQuery)->orderBy('created_at')->first(['reference_number', 'service_type', 'created_at'])
            : null;
        $oldestIdentity = $canReviewIdentity
            ? (clone $identityQuery)
                ->orderByRaw('COALESCE(submitted_at, created_at)')
                ->first(['created_at', 'submitted_at'])
            : null;

        $oldestCreatedAt = $oldestRequest?->created_at;
        $oldestLabel = $oldestRequest
            ? $oldestRequest->reference_number.' · '.$oldestRequest->serviceTitle()
            : null;
        $identitySubmittedAt = $oldestIdentity?->submitted_at ?? $oldestIdentity?->created_at;

        if ($identitySubmittedAt && (! $oldestCreatedAt || $identitySubmittedAt->lessThan($oldestCreatedAt))) {
            $oldestCreatedAt = $identitySubmittedAt;
            $oldestLabel = 'Identity review';
        }

        return [
            'can_review_permits' => $canReviewPermits,
            'can_review_identity' => $canReviewIdentity,
            'requests' => $canReviewPermits ? (clone $requestQuery)->count() : 0,
            'identity_reviews' => $canReviewIdentity ? (clone $identityQuery)->count() : 0,
            'oldest_item' => $oldestCreatedAt ? [
                'label' => $oldestLabel,
                'age_days' => (int) floor(abs(now()->diffInSeconds($oldestCreatedAt)) / 86400),
            ] : null,
        ];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return array{total: int, latest: ?string, trend: ?float}
     */
    private function cardStats(Builder $query, string $latest = 'created_at'): array
    {
        $startOfMonth = now()->startOfMonth();
        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth();
        $lastMonthSamePoint = now()->subMonthNoOverflow();

        $row = (clone $query)->toBase()->selectRaw(
            "COUNT(*) as total,
             MAX({$latest}) as latest,
             SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as this_month,
             SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as last_month",
            [$startOfMonth, $lastMonthStart, $lastMonthSamePoint]
        )->first();

        $thisMonth = (int) ($row->this_month ?? 0);
        $lastMonth = (int) ($row->last_month ?? 0);

        return [
            'total' => (int) ($row->total ?? 0),
            'latest' => $row->latest ?? null,
            'trend' => $lastMonth > 0 ? round((($thisMonth - $lastMonth) / $lastMonth) * 100, 1) : null,
        ];
    }

    private function participation(): array
    {
        $start = now()->subMonths(11)->startOfMonth();
        $monthExpression = $this->monthExpression();

        $byMonth = ServiceRequest::query()
            ->where('created_at', '>=', $start)
            ->selectRaw("{$monthExpression} as ym, COUNT(*) as total")
            ->groupBy('ym')
            ->pluck('total', 'ym');

        $months = collect(range(0, 11))->map(fn ($i) => $start->copy()->addMonths($i));

        return [
            'labels' => $months->map(fn ($month) => $month->format('M'))->all(),
            'values' => $months->map(fn ($month) => (int) ($byMonth[$month->format('Y-m')] ?? 0))->all(),
        ];
    }

    private function requestStatus(): array
    {
        $counts = ServiceRequest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'approved' => (int) ($counts['approved'] ?? 0),
            'in_progress' => (int) (($counts[ServiceRequest::PENDING] ?? 0) + ($counts[ServiceRequest::PROCESSING] ?? 0)),
            'rejected' => (int) ($counts['rejected'] ?? 0),
            'cancelled' => (int) ($counts['cancelled'] ?? 0),
        ];
    }

    private function monthExpression(): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => "to_char(created_at, 'YYYY-MM')",
            'sqlite' => "strftime('%Y-%m', created_at)",
            default => "DATE_FORMAT(created_at, '%Y-%m')",
        };
    }
}
