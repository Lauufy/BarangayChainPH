<?php

namespace App\Http\Controllers\Admin;

use App\Exports\AuditLogsExport;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AdminTableQuery;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    /** Show filtered audit records so authorized staff can review changes. */
    public function index(Request $request, AuditLogsExport $export): View
    {
        if (! AdminTableQuery::fullPage($request, ['from', 'to', 'sort', 'from_time', 'to_time'])) {
            $export->filters($request);

            return view('admin.audit-logs.index', [
                'fullPage' => false,
                'categories' => AuditLogsExport::CATEGORIES,
                'activeCategory' => $request->input('category', 'all'),
            ]);
        }

        return view('admin.audit-logs.index', [
            'fullPage' => true,
            'categories' => AuditLogsExport::CATEGORIES,
            'activeCategory' => $request->input('category', 'all'),
            'tableData' => $this->tableData($request, $export),
        ]);
    }

    public function sectionTable(Request $request, AuditLogsExport $export): View
    {
        return view('admin.audit-logs.partials.table', $this->tableData($request, $export));
    }

    private function tableData(Request $request, AuditLogsExport $export): array
    {
        $filters = $export->filters($request);
        $perPage = $request->integer('per_page', 20);
        $perPage = in_array($perPage, [10, 15, 20, 25, 50], true) ? $perPage : 20;
        $logs = $export->queryFromFilters($filters)->paginate($perPage)->setPath(route('admin.audit-logs.index'))->withQueryString();
        $logs->setCollection($logs->getCollection()->map(fn (AuditLog $log): array => $export->tableRow($log)));

        return [
            'logs' => $logs,
            'filters' => $filters,
            'categories' => AuditLogsExport::CATEGORIES,
            'actions' => $export->actions($filters['category']),
            'staff' => User::query()->whereIn('role', ['admin', 'staff'])->orderBy('name')->get(['id', 'name']),
            'isEmpty' => $logs->isEmpty(),
        ];
    }
}
