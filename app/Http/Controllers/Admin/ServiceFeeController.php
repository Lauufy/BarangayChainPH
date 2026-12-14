<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateServiceFeeRequest;
use App\Models\ServiceFee;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ServiceFeeController extends Controller
{
    public function index(): View
    {
        return view('admin.payments.fees', [
            'services' => config('barangay_services.services'),
            'fees' => ServiceFee::all()->keyBy('service_type'),
        ]);
    }

    public function update(UpdateServiceFeeRequest $request, string $slug, AuditLogger $audit): RedirectResponse
    {
        $type = config('barangay_services.services')[$slug]['type'];
        $values = ['amount' => $request->validated($slug), 'updated_by' => $request->user()->id];

        $changed = DB::transaction(function () use ($request, $slug, $type, $values, $audit) {
            $revision = $request->integer('revision');
            $fee = ServiceFee::where('service_type', $type)->lockForUpdate()->first();
            if (! $fee && $revision === 0) {
                $fee = ServiceFee::createOrFirst(['service_type' => $type], $values);
            }

            $before = [];
            if (! $fee?->wasRecentlyCreated) {
                if (! $fee || $fee->revision !== $revision) {
                    throw ValidationException::withMessages([$slug => 'This fee changed. Review the current fee before saving again.']);
                }

                $before = ['amount' => $fee->amount];
                $fee->fill($values);
                if (! $fee->isDirty('amount')) {
                    return false;
                }
                $fee->revision++;
                $fee->save();
            }

            $audit->log('service_fee.saved', $fee, $before, ['service_type' => $type, 'amount' => $fee->amount]);

            return true;
        });

        return to_route('admin.payments.fees.index')->with($changed ? 'success' : 'info',
            $changed ? 'Service fee saved.' : 'The fee is unchanged.');
    }
}
