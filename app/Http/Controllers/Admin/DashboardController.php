<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardDataService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardDataService $dashboard): View
    {
        $user = auth()->user();
        $isAdmin = $user->isAdmin();
        $can = fn (string $permission): bool => $user->hasPermission($permission);
        $firstName = str($user->name)->before(' ');
        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

        $shortcuts = collect([
            ['admin.users.index', 'User & Role Management', $isAdmin],
            ['admin.identity-verification.index', 'Identity Verification', $can('identity.review')],
            ['admin.permits.index', 'Permit Management', $can('permits.review')],
            ['admin.reports.index', 'Reports & Analytics', $can('reports.view')],
        ])->filter(fn (array $shortcut): bool => $shortcut[2]);

        $viewData = [
            'user' => $user,
            'isAdmin' => $isAdmin,
            'can' => $can,
            'firstName' => $firstName,
            'greeting' => $greeting,
            'shortcuts' => $shortcuts,
            'panel' => 'rounded-2xl border border-(--gray-200) bg-(--white) shadow-sm dark:border-white/10 dark:bg-(--gray-800)',
            'panelHead' => 'border-b border-(--gray-200) px-5 py-4 dark:border-white/10',
            'panelTitle' => 'text-base font-semibold text-(--gray-900) dark:text-(--gray-50)',
            'muted' => 'text-(--gray-500) dark:text-(--gray-400)',
            'ink' => 'text-(--gray-900) dark:text-(--gray-50)',
            'miniCard' => 'rounded-xl bg-(--gray-50) p-4 dark:bg-(--gray-900)',
            'miniTitle' => 'text-sm text-(--gray-600) dark:text-(--gray-300)',
            'miniNumber' => 'mt-1 text-2xl font-bold tabular-nums text-(--gray-900) dark:text-(--gray-50)',
        ];

        if (! $request->boolean('full')) {
            return view('admin.dashboard.index', $viewData + ['fullPage' => false]);
        }

        $charts = $dashboard->charts();

        return view('admin.dashboard.index', $viewData + [
            'fullPage' => true,
            'stats' => $dashboard->stats(),
            'workload' => $dashboard->workload($user),
            'participation' => $charts['participation'],
            'participationTotal' => array_sum($charts['participation']['values']),
            'requestStatus' => $charts['request_status'],
            'requestStatusTotal' => array_sum($charts['request_status']),
            'recentPermits' => $dashboard->recentPermits($user),
        ]);
    }

    public function stats(DashboardDataService $dashboard): View
    {
        $stats = $dashboard->stats();

        return view('admin.dashboard.partials.stats', [
            'stats' => $stats,
            'isAdmin' => auth()->user()->isAdmin(),
            'can' => fn (string $permission): bool => auth()->user()->hasPermission($permission),
        ]);
    }

    public function workload(DashboardDataService $dashboard): View
    {
        return view('admin.dashboard.partials.workload', [
            'workload' => $dashboard->workload(auth()->user()),
        ]);
    }

    public function charts(DashboardDataService $dashboard): View
    {
        $charts = $dashboard->charts();

        return view('admin.dashboard.partials.charts', [
            'panel' => 'rounded-2xl border border-(--gray-200) bg-(--white) shadow-sm dark:border-white/10 dark:bg-(--gray-800)',
            'panelTitle' => 'text-base font-semibold text-(--gray-900) dark:text-(--gray-50)',
            'muted' => 'text-(--gray-500) dark:text-(--gray-400)',
            'ink' => 'text-(--gray-900) dark:text-(--gray-50)',
            'participation' => $charts['participation'],
            'participationTotal' => array_sum($charts['participation']['values']),
            'requestStatus' => $charts['request_status'],
            'requestStatusTotal' => array_sum($charts['request_status']),
        ]);
    }

    public function recent(DashboardDataService $dashboard): View
    {
        abort_unless(auth()->user()->hasPermission('permits.review'), 403);

        return view('admin.dashboard.partials.recent', [
            'recentPermits' => $dashboard->recentPermits(auth()->user()),
            'panel' => 'rounded-2xl border border-(--gray-200) bg-(--white) shadow-sm dark:border-white/10 dark:bg-(--gray-800)',
            'panelHead' => 'border-b border-(--gray-200) px-5 py-4 dark:border-white/10',
            'panelTitle' => 'text-base font-semibold text-(--gray-900) dark:text-(--gray-50)',
            'muted' => 'text-(--gray-500) dark:text-(--gray-400)',
        ]);
    }
}
