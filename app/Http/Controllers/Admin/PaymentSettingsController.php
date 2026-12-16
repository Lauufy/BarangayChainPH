<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\PaymentSetting;
use App\Models\ServiceFee;
use App\Services\AuditLogger;
use App\Services\PaymentService;
use App\Support\AdminTableQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentSettingsController extends Controller
{
    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['fees', 'discounts', 'methods'], true) ? $request->query('tab') : 'methods';
        $choices = match ($tab) {
            'fees' => ['free' => 'Free', 'paid' => 'With fee'],
            'discounts' => ['all' => 'All services', 'specific' => 'Specific service'],
            default => ['active' => 'Active', 'disabled' => 'Disabled'],
        };
        $filters = $request->validate(AdminTableQuery::rules($request->query()) + [
            'filter' => ['nullable', 'string', Rule::in(array_keys($choices))],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        $filter = $filters['filter'] ?? null;
        $search = AdminTableQuery::search($request);
        $query = match ($tab) {
            'fees' => ServiceFee::query(),
            'discounts' => Discount::query(),
            default => PaymentSetting::query(),
        };
        AdminTableQuery::dates($query, $filters, 'updated_at');
        AdminTableQuery::order($query, $filters, 'updated_at');
        $data = compact('tab', 'choices', 'filters');
        $services = ServiceFee::catalog();

        if ($tab === 'fees') {
            // Unsaved catalog entries are free and have no update date.
            $fees = $query->pluck('amount', 'service_type');
            $positions = $fees->keys()->flip();
            $services = collect($services)->filter(function ($service) use ($fees, $filters, $filter, $search) {
                $type = $service['type'];
                if ((isset($filters['from']) || isset($filters['to'])) && ! $fees->has($type)) {
                    return false;
                }

                return str_contains(mb_strtolower($service['title']), mb_strtolower($search))
                    && (! $filter || (($fees[$type] ?? 0) > 0) === ($filter === 'paid'));
            })->sortBy(fn ($service) => $positions[$service['type']] ?? PHP_INT_MAX)->values();
            $data += compact('services', 'fees');
        } elseif ($tab === 'discounts') {
            if ($filter === 'specific') {
                $query->whereNotNull('service_type');
            } elseif ($filter === 'all') {
                $query->whereNull('service_type');
            }
            if ($search !== '') {
                AdminTableQuery::matches($query, $search, ['name']);
            }
            $data += ['services' => $services, 'discounts' => $query->get()];
        } else {
            if ($filter) {
                $query->where('active', $filter === 'active');
            }
            if ($search !== '') {
                AdminTableQuery::matches($query, $search, ['name', 'account_name']);
            }
            $data['options'] = $query->get();
        }

        $data['stats'] = Payment::managementStats();

        return view('admin.payments.settings', $data);
    }

    public function fee(Request $request, AuditLogger $audit)
    {
        $data = $request->validate([
            'service_type' => ['required', 'string', Rule::in(array_column(ServiceFee::catalog(), 'type'))],
            'fee' => ['required', 'numeric', 'regex:/^\d{1,7}(\.\d{1,2})?$/D'],
        ], ['fee.regex' => 'Enter a nonnegative peso fee with up to two decimal places.']);
        DB::transaction(function () use ($data, $audit) {
            $fee = ServiceFee::firstOrCreate(['service_type' => $data['service_type']], ['amount' => 0]);
            $fee = ServiceFee::lockForUpdate()->findOrFail($fee->id);
            $before = $fee->amount;
            $fee->update(['amount' => PaymentService::units($data['fee'])]);
            if ($fee->wasChanged('amount')) {
                $audit->log('service_fee_changed', $fee, ['amount' => $before], $fee->only('amount', 'service_type'));
            }
        });

        return back()->with('success', 'Service fee saved for future approvals.');
    }

    public function discount(Request $request, AuditLogger $audit)
    {
        return $this->editDiscount($request, $audit, new Discount);
    }

    public function editDiscount(Request $request, AuditLogger $audit, Discount $discount)
    {
        if ($discount->automatic()) {
            throw ValidationException::withMessages(['name' => 'The automatic senior Cedula rate is managed by the system.']);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::notIn([Discount::SENIOR_CEDULA]), Rule::unique('discounts')->ignore($discount)],
            'kind' => 'required|in:percent,fixed,rate',
            'service_type' => ['nullable', 'required_if:kind,rate', 'string', Rule::in(array_column(config('barangay_services.services'), 'type'))],
            'value' => ['required', 'numeric', 'min:0.01', 'regex:/^\d{1,7}(\.\d{1,2})?$/D', $request->input('kind') === 'percent' ? 'max:100' : 'max:9999999.99'],
        ]);
        $data['final_price'] = $data['kind'] === 'rate';
        if ($data['final_price']) {
            $data['kind'] = 'fixed';
        }
        $data['value'] = PaymentService::units($data['value']);
        DB::transaction(function () use ($data, $discount, $audit) {
            $old = $discount->only('name', 'kind', 'value', 'service_type', 'final_price');
            $discount->fill($data)->save();
            $audit->log($discount->wasRecentlyCreated ? 'discount_created' : 'discount_updated', $discount, $old, $data);
        });

        return back()->with('success', 'Discount saved.');
    }

    public function toggle(Request $request, PaymentSetting $option, AuditLogger $audit)
    {
        $data = $request->validate(['active' => 'required|boolean', 'revision' => 'required|integer']);
        DB::transaction(function () use ($option, $data, $audit) {
            $row = $this->lockOption($option->id, $data['revision']);
            $row->update(['active' => (bool) $data['active'], 'revision' => $row->revision + 1]);
            $audit->log('payment_method_status', $row, [], ['active' => $row->active]);
        });

        return back()->with('success', 'Payment method updated.');
    }

    private function lockOption(int $id, int $revision): PaymentSetting
    {
        $row = PaymentSetting::lockForUpdate()->findOrFail($id);
        if ($row->revision !== $revision) {
            throw ValidationException::withMessages(['payment' => 'This account changed. Refresh before continuing.']);
        }

        return $row;
    }

    public function settings(Request $request, PaymentService $payments, AuditLogger $audit)
    {
        $request->validate(['option_id' => 'nullable|integer', 'revision' => 'required_with:option_id|nullable|integer']);
        $option = $request->filled('option_id') ? PaymentSetting::findOrFail($request->integer('option_id')) : new PaymentSetting;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('payment_settings')->ignore($option)],
            'account_name' => 'required|string|max:120',
            'account_number' => ['required', 'string', 'max:60', 'regex:/^[0-9][0-9 -]*$/D'],
            'instructions' => 'required|string|max:1500',
            'qr' => $option->exists ? ['nullable', ...array_slice(PaymentService::IMAGE, 1)] : PaymentService::IMAGE,
        ]);
        $image = $data['qr'] ?? null;
        unset($data['qr']);
        $save = function ($path) use ($data, $audit, $option, $request) {
            $row = $option->exists ? $this->lockOption($option->id, $request->integer('revision')) : $option;
            $row->fill($data);
            $row->revision = ($row->revision ?? 0) + 1;
            if ($path) {
                $row->qr_path = $path;
            }
            $row->save();
            $audit->log('payment_settings_updated', $row, [], ['revision' => $row->revision]);
        };
        if ($image) {
            $payments->storeImage($image, $save);
        } else {
            DB::transaction(fn () => $save(null));
        }

        return back()->with('success', 'Payment method saved.');
    }
}
