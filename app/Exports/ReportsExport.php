<?php

namespace App\Exports;

use App\Exports\Contracts\AdminReportExport;
use App\Services\InsightService;
use App\Services\ReportDataService;
use App\Services\ReportFilters;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportsExport implements AdminReportExport
{
    public function __construct(
        private ReportFilters $filters,
        private ReportDataService $reportData,
        private InsightService $insights,
    ) {}

    public function data(Request $request): array
    {
        $groups = config('reports.categories');
        $allowed = collect($groups)->flatMap(fn (array $group): array => $group['datasets'])->keys()->all();
        $selection = $request->validate([
            'scope' => ['sometimes', Rule::in(['custom', 'all'])],
            'datasets' => ['required_if:scope,custom', 'array', 'list', 'min:1', 'max:'.count($allowed)],
            'datasets.*' => ['required', 'string', 'distinct', Rule::in($allowed)],
        ], ['datasets.required_if' => 'Choose at least one report dataset.']);
        $selected = ($selection['scope'] ?? null) === 'custom' ? $selection['datasets'] : $allowed;
        $filters = $this->filters->validate($request);
        $selectedPermit = collect(config('barangay_services.services', []))->firstWhere('type', $filters['permit_type']);
        $metadata = [
            'from' => $filters['from']->toDateString(),
            'to' => $filters['to']->toDateString(),
            'permit_type' => $filters['permit_type'],
            'grouping' => $filters['grouping'],
        ];
        $sections = $this->sections($groups, $selected, $filters, $request->query('format') === 'pdf');
        $generatedAt = now('Asia/Manila');
        $generator = $request->user()?->name ?? 'Unknown';

        return [
            'filename' => 'barangay-report-'.$metadata['from'].'-to-'.$metadata['to'],
            'filters' => $metadata + (isset($selection['scope']) ? [
                'scope' => $selection['scope'],
                'datasets' => $selected,
            ] : []),
            'csv_rows' => $this->rows($sections),
            'pdf_view' => 'admin.reports.pdf',
            'pdf_data' => [
                'sections' => $sections,
                'filters' => $filters,
                'selectedPermit' => $selectedPermit,
                'generatedAt' => $generatedAt,
                'generatorName' => $generator,
            ],
        ];
    }

    private function sections(array $groups, array $selected, array $filters, bool $pdf): array
    {
        $sections = [];

        foreach ($groups as $group => $definition) {
            $datasets = array_intersect_key($definition['datasets'], array_flip($selected));
            if ($datasets === []) {
                continue;
            }

            $tables = match ($group) {
                'requests' => $this->requestTables($filters),
                'payments' => $this->reportData->paymentsTab($filters)['tables'],
                'citizens' => $this->citizenTables($filters),
                'verification' => $this->verificationTables($filters, array_key_exists('ledger', $datasets), $pdf),
                'staff' => $this->staffTables($filters),
                'insights' => ['insights' => [
                    ['Type', 'Severity', 'Message'],
                    array_map(fn (array $row): array => [Str::headline($row['type']), ucfirst($row['severity']), $row['message']], $this->insights->insights($filters)),
                ]],
            };
            $sections[] = [
                'label' => $definition['label'],
                'tables' => array_map(fn (string $key, string $label): array => [
                    'label' => $label, 'headings' => $tables[$key][0], 'rows' => $tables[$key][1],
                ], array_keys($datasets), array_values($datasets)),
            ];
        }

        return $sections;
    }

    private function requestTables(array $filters): array
    {
        $data = $this->reportData->requestsTab($filters);
        $summary = $data['summary'];
        $previous = $data['previous_summary'];
        $trends = $data['trends'];
        $processing = array_column($data['processing_by_type'], 'hours', 'label');

        return [
            'requests-summary' => [['Metric', 'Value', 'Previous period'], [
                ['Total requests', $summary['total'], $previous['total']],
                ['Pending', $summary['pending']],
                ['Corrections required', $summary['resubmission_required']],
                ['Processing', $summary['processing']],
                ['In progress', $summary['in_progress'], $previous['in_progress']],
                ['Approved', $summary['approved'], $previous['approved']],
                ['Rejected', $summary['rejected']],
                ['Cancelled', $summary['cancelled']],
                ['Overdue applications', $summary['overdue']],
                ['Oldest pending request (days)', $summary['oldest_pending']['age_days'] ?? 'No pending requests'],
                ['Approval rate of decisions', $summary['decisions'] ? $summary['approval_rate'].'%' : 'No decisions'],
                ['Rejection rate of decisions', $summary['decisions'] ? $summary['rejection_rate'].'%' : 'No decisions'],
                ['Average processing time (hours)', $summary['average_processing_hours'] ?? 'No data', $previous['average_processing_hours'] ?? 'No data'],
            ]],
            'requests-trends' => $this->trendTable($trends['labels'], [
                'Requests' => $trends['total'], 'In progress' => $trends['in_progress'], 'Approved' => $trends['approved'],
                'Average processing hours' => $trends['average_processing_hours'],
            ]),
            'permit-types' => [['Permit type', 'Requests', 'Average processing hours'], array_map(
                fn (array $row): array => [$row['label'], $row['value'], $processing[$row['label']] ?? 'No data'],
                $data['by_permit_type']
            )],
        ];
    }

    private function citizenTables(array $filters): array
    {
        $citizens = $this->reportData->citizensTab($filters)['citizens'];
        $trend = $citizens['registration_trend'];

        return [
            'identity-status' => [['Metric', 'Value'], [
                ['Registered citizens (all-time)', $citizens['total']],
                ['Verified', $citizens['verified']],
                ['Pending', $citizens['pending']],
                ['Rejected', $citizens['rejected']],
                ['Unverified', $citizens['unverified']],
                ['Verification completion', $citizens['total'] ? round(100 * $citizens['verified'] / $citizens['total'], 1).'%' : '0%'],
                ['Identity approval rate', $citizens['review_count'] ? $citizens['approval_rate'].'%' : 'No decisions'],
                ['Identity rejection rate', $citizens['review_count'] ? $citizens['rejection_rate'].'%' : 'No decisions'],
                ['Rate period', $citizens['review_period_label']],
                ['Reviews in rate calculation', $citizens['review_count']],
                ['Approved reviews', $citizens['approved_reviews']],
                ['Rejected reviews', $citizens['rejected_reviews']],
            ]],
            'citizen-registrations' => $this->trendTable($trend['labels'], ['New accounts' => $trend['values']]),
        ];
    }

    private function verificationTables(array $filters, bool $includeLedger, bool $pdf): array
    {
        $data = $this->reportData->verificationTab($filters, $includeLedger);
        $documents = $data['documents'];
        $blockchain = $data['blockchain'];
        $activity = $blockchain['activity'];

        if ($includeLedger && $pdf && $blockchain['total'] > 1500) {
            throw ValidationException::withMessages([
                'format' => 'Choose CSV or Excel for this date range, or shorten it to export up to 1,500 ledger transactions as PDF.',
            ]);
        }

        return [
            'document-results' => [['Metric', 'Value'], [
                ['Documents issued', $documents['documents_issued']],
                ['Verification attempts', $documents['verification_attempts']],
                ['Valid', $documents['valid']],
                ['Invalid results', $documents['invalid']],
                ['Revoked results', $documents['revoked']],
                ['Other results', $documents['other']],
                ['Valid verification rate', $documents['verification_attempts'] ? $documents['valid_rate'].'%' : 'No attempts'],
                ['Documents revoked during period', $documents['documents_revoked']],
                ['Never verified', $documents['without_verification']],
                ['Verification attempts note', 'Verification attempts are counted from the date logging began.'],
            ]],
            'latest-document-results' => [['Latest result', 'Requests'], array_map(
                fn (string $status, int $count): array => [Str::headline($status), $count],
                array_keys($documents['latest_results']),
                array_values($documents['latest_results'])
            )],
            'blockchain-activity' => $this->trendTable($activity['labels'], array_column($activity['datasets'], 'data', 'label')),
            'ledger' => [['Reference number', 'Document type', 'Status', 'Transaction hash', 'Explorer link', 'Date (PHT)'],
                LazyCollection::make($blockchain['recent'])->map(fn (array $row): array => [
                    $row['reference_number'], $row['document_type'], $row['status'], $row['transaction_hash'],
                    $row['explorer_url'], $row['date']?->copy()->setTimezone('Asia/Manila')->toDateTimeString(),
                ]),
            ],
        ];
    }

    private function staffTables(array $filters): array
    {
        $staff = $this->reportData->staffTab($filters, allRows: true)['staff_performance'];

        return [
            'staff-decisions' => [['Staff member', 'Processed', 'Approved', 'Rejected', 'Average processing hours'], [
                ...array_map(fn (array $row): array => [
                    $row['staff_name'], $row['processed'], $row['approved'], $row['rejected'], $row['average_processing_hours'] ?? 'No data',
                ], $staff['staff']),
                ['Completed decisions without a recorded processor', $staff['unattributed']],
            ]],
            'staff-workload' => [['Staff member', 'Open requests'], [
                ...array_map(null, $staff['workload']['labels'], $staff['workload']['values']),
                ['Total pending workload', $staff['totals']['pending_workload']],
                ['Overdue', $staff['totals']['overdue']],
            ]],
        ];
    }

    private function trendTable(array $labels, array $series): array
    {
        $rows = [];
        foreach ($labels as $index => $label) {
            $rows[] = [$label, ...array_values(array_map(fn (array $values): mixed => $values[$index] ?? 'No data', $series))];
        }

        return [['Period', ...array_keys($series)], $rows];
    }

    private function rows(array $sections): iterable
    {
        foreach ($sections as $section) {
            yield [$section['label']];
            foreach ($section['tables'] as $table) {
                yield [$table['label']];
                yield $table['headings'];
                yield from $table['rows'];
                yield [];
            }
        }
    }
}
