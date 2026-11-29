<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportFilterRequest;
use App\Models\User;
use App\Services\InsightService;
use App\Services\ReportDataService;
use App\Services\ReportService;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(
        ReportFilterRequest $request,
        ReportService $reports,
        ReportDataService $reportData,
        InsightService $insights
    ): View {
        $filters = $request->filters();
        $user = $request->user();

        if ($user->isStaff()) {
            return view('admin.reports.index', [
                ...$this->reportPageStyles(),
                'isStaff' => true,
                'filters' => $filters,
                'staffAccess' => $reports->staffAccess($user),
            ]);
        }

        $viewData = [
            ...$this->reportPageStyles(),
            'filters' => $filters,
            'exportQuery' => $this->exportQuery($filters),
            'isStaff' => false,
        ];

        if (! $request->boolean('full')) {
            return view('admin.reports.index', $viewData + ['fullPage' => false]);
        }

        $tab = $request->query('tab');
        $activeTab = is_string($tab) && in_array($tab, ['requests', 'citizens', 'verification', 'staff'], true)
            ? $tab
            : 'requests';

        return view('admin.reports.index', $viewData + [
            'fullPage' => true,
            'activeTab' => $activeTab,
            'pulseData' => $this->pulseData($filters, $user->role, $reportData, $insights) + ['fullPage' => true],
            'activeTabData' => $this->tabData($activeTab, $filters, $user, $reportData),
        ]);
    }

    public function section(
        ReportFilterRequest $request,
        ReportDataService $reportData,
        InsightService $insights
    ): View {
        abort_unless($request->user()?->isAdmin(), 403);

        return view('admin.reports.partials.pulse', $this->pulseData(
            $request->filters(),
            $request->user()->role,
            $reportData,
            $insights
        ));
    }

    public function tab(ReportFilterRequest $request, ReportDataService $reportData): View
    {
        $user = $request->user();
        abort_unless($user?->isAdmin(), 403);

        $tab = $request->route('tab');
        abort_unless(in_array($tab, ['requests', 'citizens', 'verification', 'staff'], true), 404);

        return view("admin.reports.tabs.{$tab}", $this->tabData($tab, $request->filters(), $user, $reportData));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function pulseData(
        array $filters,
        string $role,
        ReportDataService $reportData,
        InsightService $insights
    ): array {
        return [
            ...$this->reportPageStyles(),
            'pulse' => Cache::remember(
                $this->reportCacheKey('pulse', $filters, $role),
                now()->addSeconds(60),
                fn (): array => $reportData->pulse($filters)
            ),
            'insights' => Cache::remember(
                $this->reportCacheKey('insights', $filters, $role),
                now()->addSeconds(60),
                fn (): array => $insights->insights($filters)
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function tabData(
        string $tab,
        array $filters,
        User $user,
        ReportDataService $reportData
    ): array {
        $data = Cache::remember(
            $this->reportCacheKey("tab:{$tab}", $filters, $user->role),
            now()->addSeconds(60),
            fn (): array => match ($tab) {
                'requests' => $reportData->requestsTab($filters),
                'citizens' => $reportData->citizensTab($filters),
                'verification' => $reportData->verificationTab($filters),
                'staff' => $reportData->staffTab($filters),
            }
        );

        return [
            ...$this->reportPageStyles(),
            ...$data,
            ...($tab === 'requests' ? $this->reportPagePresentation($data, $filters) : []),
            'filters' => $filters,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reportPageStyles(): array
    {
        return [
            'heading' => 'font-semibold text-slate-900 dark:text-slate-100',
            'muted' => 'text-sm text-slate-500 dark:text-slate-400',
            'card' => 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900',
            'label' => 'block text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400',
            'focus' => 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:focus-visible:outline-blue-300',
            'metricCard' => 'flex min-h-44 flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-blue-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-blue-700',
            'statBox' => 'grid grid-cols-1 min-[420px]:grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900',
            'ledgerBtn' => 'inline-flex h-10 items-center whitespace-nowrap rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700',
            'scopeAll' => 'rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300',
            'scopePeriod' => 'rounded-full bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 dark:bg-blue-950/50 dark:text-blue-300',
            'days' => fn (int $count): string => $count.($count === 1 ? ' day' : ' days'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function reportPagePresentation(array $data, array $filters): array
    {
        $summary = $data['summary'];
        $comparisons = $data['comparisons'];
        $trends = $data['trends'];
        $averageHours = $summary['average_processing_hours'];
        $averageLabel = $averageHours === null ? '—' : number_format($averageHours, 2).' hrs';

        $metricCards = [
            ['Total Requests', $summary['total'], 'total', $comparisons['total']],
            ['In Progress', $summary['in_progress'], 'in_progress', $comparisons['in_progress']],
            ['Approved', $summary['approved'], 'approved', $comparisons['approved']],
            ['Average Processing Time', $averageLabel, 'processing_time', $comparisons['average_processing_hours']],
        ];

        $metricCards = array_map(function (array $metric) use ($trends): array {
            [$label, $value, $chartKey, $change] = $metric;
            $sparklineValues = match ($chartKey) {
                'processing_time' => $trends['average_processing_hours'],
                'in_progress' => $trends['in_progress'],
                'approved' => $trends['approved'],
                default => $trends['total'],
            };

            return [
                $label,
                $value,
                $this->comparisonText($change),
                $this->comparisonClass($change),
                $sparklineValues,
            ];
        }, $metricCards);

        return [
            'metricCards' => $metricCards,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{from: string, to: string, permit_type: ?string, grouping: string}
     */
    private function exportQuery(array $filters): array
    {
        return [
            'from' => $filters['from']->toDateString(),
            'to' => $filters['to']->toDateString(),
            'permit_type' => $filters['permit_type'],
            'grouping' => $filters['grouping'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function reportCacheKey(string $section, array $filters, string $role): string
    {
        $cacheFilters = [
            'from' => $filters['from']->toDateString(),
            'to' => $filters['to']->toDateString(),
            'permit_type' => $filters['permit_type'],
            'grouping' => $filters['grouping'],
        ];

        return 'admin-reports:'.$section.':'.$role.':'.hash('sha256', serialize($cacheFilters));
    }

    private function comparisonText(?float $change): string
    {
        return $change === null
            ? 'No prior data'
            : ($change === 0.0 ? 'No change vs prior' : number_format($change, 1).'% vs prior');
    }

    private function comparisonClass(?float $change): string
    {
        return $change !== null && $change > 0
            ? 'text-emerald-700 dark:text-emerald-300'
            : ($change !== null && $change < 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500 dark:text-slate-400');
    }
}
