<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportFilterRequest;
use App\Models\User;
use App\Services\InsightService;
use App\Services\ReportDataService;
use App\Services\ReportService;
use App\Support\AdminTableQuery;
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

        $tab = $request->query('tab');
        $activeTab = is_string($tab) && array_key_exists($tab, config('reports.categories')) && $tab !== 'insights'
            ? $tab
            : 'requests';

        $viewData = [
            'activeTab' => $activeTab,
            ...$this->reportPageStyles(),
            'filters' => $filters,
            'exportQuery' => $this->exportQuery($filters),
            'isStaff' => false,
        ];

        if (! AdminTableQuery::fullPage($request, ['transactions_from', 'transactions_to', 'sort'])) {
            return view('admin.reports.index', $viewData + ['fullPage' => false]);
        }

        return view('admin.reports.index', $viewData + [
            'fullPage' => true,
            'pulseData' => $this->insightData($filters, $user->role, $insights),
            'activeTabData' => $this->tabData($activeTab, $filters, $user, $reportData),
        ]);
    }

    public function section(
        ReportFilterRequest $request,
        InsightService $insights
    ): View {
        abort_unless($request->user()?->isAdmin(), 403);

        return view('admin.reports.partials.pulse', $this->insightData(
            $request->filters(),
            $request->user()->role,
            $insights
        ));
    }

    public function tab(ReportFilterRequest $request, ReportDataService $reportData): View
    {
        $user = $request->user();
        abort_unless($user?->isAdmin(), 403);

        $tab = $request->route('tab');
        abort_unless(in_array($tab, ['requests', 'payments', 'citizens', 'verification', 'staff'], true), 404);

        return view("admin.reports.tabs.{$tab}", $this->tabData($tab, $request->filters(), $user, $reportData));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function insightData(
        array $filters,
        string $role,
        InsightService $insights
    ): array {
        return [
            ...$this->reportPageStyles(),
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
        if ($tab === 'payments') {
            return $this->reportPageStyles() + $reportData->paymentsTab($filters) + ['filters' => $filters];
        }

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
            ...($tab === 'requests' ? $this->reportPagePresentation($data) : []),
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
            'card' => 'rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 dark:border-slate-700 dark:bg-slate-900',
            'focus' => 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:focus-visible:outline-blue-300',
            'scopeAll' => 'rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300',
            'scopePeriod' => 'rounded-full bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 dark:bg-blue-950/50 dark:text-blue-300',
            'days' => fn (int $count): string => $count.($count === 1 ? ' day' : ' days'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function reportPagePresentation(array $data): array
    {
        return ['trendComparison' => $this->comparisonText($data['comparisons']['total'])];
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
            ...array_intersect_key($filters, array_flip(['transactions_from', 'transactions_to', 'sort'])),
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
            ...array_intersect_key($filters, array_flip(['transactions_from', 'transactions_to', 'sort'])),
        ];

        return 'admin-reports:'.$section.':'.$role.':'.hash('sha256', serialize($cacheFilters));
    }

    private function comparisonText(?float $change): string
    {
        return $change === null
            ? 'No prior data'
            : ($change === 0.0 ? 'No change vs prior' : number_format($change, 1).'% vs prior');
    }
}
