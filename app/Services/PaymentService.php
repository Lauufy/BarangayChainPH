<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\ServiceFee;
use App\Models\ServiceRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(private AuditLogger $audit) {}

    // Only initialize once. Later checkout attempts must retain the original fee.
    public function initialize(ServiceRequest $request): Payment
    {
        return DB::transaction(function () use ($request) {
            $locked = ServiceRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            $existing = $locked->payments()->latest('id')->first();
            if ($existing) {
                return $existing;
            }

            $fee = ServiceFee::where('service_type', $locked->service_type)->sharedLock()->first();
            if (! $fee) {
                throw ValidationException::withMessages(['service_type' => 'The fee for this service has not been configured.']);
            }

            $payment = new Payment;
            $payment->reference_number = 'PAY-'.Str::ulid();
            $payment->amount = $fee->amount;
            $payment->currency = 'PHP';
            $payment->status = PaymentStatus::Unpaid;
            if ($fee->amount === '0.00') {
                $payment->status = PaymentStatus::Waived;
                $payment->waived_at = now('UTC');
                $payment->waiver_reason = 'Free service';
            }

            $locked->payments()->save($payment);
            $this->audit->log('payment.initialized', $payment, [], [
                'service_request_id' => $locked->id,
                'amount' => $payment->amount,
                'status' => $payment->status->value,
                'waiver_reason' => $payment->waiver_reason,
            ]);

            return $payment;
        });
    }
}
