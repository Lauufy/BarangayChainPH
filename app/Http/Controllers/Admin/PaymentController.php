<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\AuditLogger;
use App\Services\XenditClient;
use App\Support\AdminTableQuery;
use App\Support\PaymentDates;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PaymentController
{
    public function index(Request $request, AuditLogger $audit): View
    {
        $statuses = collect(PaymentStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->name])->all();
        $methods = ['cash' => 'Cash'];
        foreach (XenditClient::METHODS as $method) {
            $methods[$method] = $method.' (TEST)';
        }

        $filters = $request->validate(AdminTableQuery::rules($request->query()) + [
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(array_keys($statuses))],
            'method' => ['nullable', 'string', Rule::in(array_keys($methods))],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 15, 25, 50])],
            'detail' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = Payment::query()->select('payments.*')
            ->join('service_requests as sr', 'sr.id', '=', 'payments.service_request_id')
            ->with('serviceRequest:id,reference_number,service_type,applicant_name');
        $search = AdminTableQuery::search($request);
        if ($search !== '') {
            AdminTableQuery::matches($query, $search, ['payments.reference_number', 'sr.reference_number', 'sr.applicant_name']);
        }
        foreach (['method', 'status'] as $field) {
            if (filled($filters[$field] ?? null)) {
                $query->where('payments.'.$field, $filters[$field]);
            }
        }
        $date = PaymentDates::column('payments.created_at');
        foreach (['from' => '>=', 'to' => '<'] as $key => $operator) {
            if (filled($filters[$key] ?? null)) {
                $query->whereRaw("{$date} {$operator} ?", [PaymentDates::boundary($filters[$key], $key === 'to')]);
            }
        }
        $params = array_diff_key($filters, array_flip(['page', 'detail']));
        $payments = AdminTableQuery::order($query, $filters, $date, 'payments.id')
            ->paginate($filters['per_page'] ?? 10)->appends($params);
        $detail = isset($filters['detail']) ? $payments->getCollection()->find($filters['detail']) : null;
        if ($detail) {
            $detail->load('collector:id,name');
            $audit->log('payment.details_viewed', $detail);
        } else {
            $audit->log('payment.list_viewed', $request->user(), [], ['filters' => array_keys($params)]);
        }

        return view('admin.payments.index', compact('payments', 'methods', 'statuses', 'params', 'detail'));
    }
}
