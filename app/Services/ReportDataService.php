<?php

namespace App\Services;

use App\Support\PaymentDates;
use Illuminate\Support\Facades\DB;

class ReportDataService
{
    public function __construct(
        private ReportService $reports,
    ) {}

    public function paymentsTab(array $filters): array
    {
        $from = PaymentDates::boundary($filters['from']->toDateString());
        $until = PaymentDates::boundary($filters['to']->toDateString(), true);
        $query = DB::table('payments as p')->join('service_requests as sr', 'sr.id', '=', 'p.service_request_id')
            ->where('p.currency', 'PHP')
            ->when($filters['permit_type'] ?? null, fn ($q, $type) => $q->where('sr.service_type', $type))
            ->select(['sr.service_type', 'p.method'])
            ->groupBy('sr.service_type', 'p.method')->orderBy('sr.service_type')->orderBy('p.method');

        // Use event dates independently so a later refund never rewrites the original collection period.
        $cents = 'CAST(ROUND(p.amount * 100) AS BIGINT)';
        $events = [
            'paid_at' => ['gross', "p.status IN ('paid','refunded')"],
            'refunded_at' => ['refunds', "p.status = 'refunded'"],
            'waived_at' => ['waivers', "p.status = 'waived'"],
        ];
        foreach ($events as $column => [$alias, $confirmed]) {
            $date = PaymentDates::column('p.'.$column);
            $query->selectRaw("SUM(CASE WHEN {$confirmed} AND {$date} >= ? AND {$date} < ? THEN {$cents} ELSE 0 END) AS {$alias}", [$from, $until]);
        }
        // Outstanding is a current balance. Ignore superseded attempts and closed applications.
        $query->selectRaw("SUM(CASE WHEN p.status IN ('unpaid','pending','failed','expired')
            AND sr.status IN ('pending','processing','resubmission_required')
            AND NOT EXISTS (SELECT 1 FROM payments newer WHERE newer.service_request_id = p.service_request_id AND newer.id > p.id)
            THEN {$cents} ELSE 0 END) AS outstanding");

        $titles = $this->reports->documentTypeTitles();
        $cash = $test = ['gross' => 0, 'refunds' => 0];
        $waived = $outstanding = 0;
        $breakdown = [];
        $money = static fn (int $amount): string => ($amount < 0 ? '-' : '').intdiv(abs($amount), 100).'.'.sprintf('%02d', abs($amount) % 100);
        foreach ($query->get() as $row) {
            $waived += (int) $row->waivers;
            $outstanding += (int) $row->outstanding;
            $gross = (int) $row->gross;
            $refunds = (int) $row->refunds;
            if (! $gross && ! $refunds) {
                continue;
            }
            if ($row->method === 'cash') {
                $cash['gross'] += $gross;
                $cash['refunds'] += $refunds;
            } else {
                $test['gross'] += $gross;
                $test['refunds'] += $refunds;
            }
            $breakdown[] = [
                $titles[$row->service_type] ?? $row->service_type,
                $row->method === 'cash' ? 'Cash' : $row->method.' (TEST)',
                $money($gross), $money($refunds), $money($gross - $refunds),
            ];
        }

        $totals = [
            'Cash collected' => $cash['gross'],
            'Cash refunded' => $cash['refunds'],
            'Net cash' => $cash['gross'] - $cash['refunds'],
            'Xendit collected (TEST)' => $test['gross'],
            'Xendit refunded (TEST)' => $test['refunds'],
            'Net Xendit (TEST)' => $test['gross'] - $test['refunds'],
            'Fees waived' => $waived,
            'Outstanding now (all dates)' => $outstanding,
        ];

        return ['tables' => [
            'payment-totals' => [['Metric', 'Amount (PHP)'], array_map(null, array_keys($totals), array_values(array_map($money, $totals)))],
            'payment-breakdown' => [['Service', 'Method', 'Collected', 'Refunded', 'Net'], $breakdown],
        ]];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function requestsTab(array $filters): array
    {
        $summary = $this->reports->summary($filters);
        $previousSummary = $this->reports->summary($this->reports->previousPeriodFilters($filters));

        return [
            'summary' => $summary,
            'previous_summary' => $previousSummary,
            'comparisons' => $this->comparisons($summary, $previousSummary),
            'trends' => $this->reports->trends($filters),
            'by_permit_type' => $this->reports->byPermitType($filters),
            'processing_by_type' => $this->reports->processingByPermitType($filters),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function citizensTab(array $filters): array
    {
        return [
            'citizens' => [
                ...$this->reports->citizenVerification($filters),
                'registration_trend' => $this->reports->citizenRegistrationTrend($filters),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function verificationTab(array $filters, bool $allRows = false): array
    {
        $blockchain = $this->reports->blockchainTransactions($filters, $allRows);
        $blockchain['activity'] = $this->reports->blockchainActivityTrend($filters);

        return [
            'documents' => $this->reports->documentVerification($filters),
            'blockchain' => $blockchain,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function staffTab(array $filters, bool $allRows = false): array
    {
        return [
            'staff_performance' => $this->reports->staffPerformance($filters, $allRows),
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $previous
     * @return array<string, ?float>
     */
    private function comparisons(array $current, array $previous): array
    {
        $changes = [];

        foreach (['total', 'in_progress', 'approved', 'average_processing_hours'] as $key) {
            $now = $current[$key];
            $before = $previous[$key];

            $changes[$key] = $now === null || $before === null
                ? null
                : ($before === 0
                    ? ($now === 0 ? 0.0 : null)
                    : round((($now - $before) / $before) * 100, 1));
        }

        return $changes;
    }
}
