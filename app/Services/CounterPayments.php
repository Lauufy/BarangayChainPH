<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\ServiceRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CounterPayments
{
    public function __construct(private XenditPayments $gateway, private AuditLogger $audit) {}

    public function assign(ServiceRequest $request, string $quoted): Payment
    {
        return DB::transaction(function () use ($request, $quoted) {
            $locked = $this->lock($request);
            if ($locked->payments()->exists()) {
                $this->stale();
            }
            $payment = app(PaymentService::class)->initialize($locked);
            if ($payment->amount !== $quoted) {
                $this->stale();
            }

            return $payment;
        });
    }

    public function settle(ServiceRequest $request, string $reference, ?string $received, ?string $reason): Payment
    {
        $payment = $request->payments()->latest('id')->first();
        if (! $payment || $payment->reference_number !== $reference || ! $this->eligible($request)
            || $payment->currency !== 'PHP' || $this->centavos($payment->amount) <= 0) {
            $this->stale();
        }

        if ($received !== null && $this->centavos($received) < $this->centavos($payment->amount)) {
            throw ValidationException::withMessages(['amount_received' => 'The amount received must cover the full service fee.']);
        }
        if ($received === null && blank($reason)) {
            throw ValidationException::withMessages(['waiver_reason' => 'Enter a reason for waiving the fee.']);
        }

        // Do not hold a database lock over HTTP. Recheck the latest attempt under the request lock.
        if ($payment->status === PaymentStatus::Pending && ! $this->gateway->cancelForSettlement($payment)) {
            $this->audit->log('payment.counter_settlement_failed', $payment, [], ['reason' => 'online_payment_unresolved_or_paid']);
            throw ValidationException::withMessages(['payment' => 'Online payment is confirmed or still unresolved. Do not collect cash or waive the fee. Refresh the request.']);
        }

        return DB::transaction(function () use ($request, $payment, $received, $reason) {
            $locked = $this->lock($request);
            $current = $locked->payments()->latest('id')->lockForUpdate()->firstOrFail();
            if (! $current->is($payment) || $current->amount !== $payment->amount
                || ! in_array($current->status, [PaymentStatus::Unpaid, PaymentStatus::Failed, PaymentStatus::Expired], true)) {
                $this->stale();
            }

            $before = ['status' => $current->status->value, 'reference' => $current->reference_number];
            if ($current->status !== PaymentStatus::Unpaid) {
                // Keep the canceled online attempt for reconciliation and history.
                $current = new Payment;
                $current->reference_number = 'PAY-'.Str::ulid();
                $current->amount = $payment->amount;
                $current->currency = 'PHP';
            }

            if ($received !== null) {
                $current->status = PaymentStatus::Paid;
                $current->method = 'cash';
                $current->amount_received = $received;
                $change = $this->centavos($received) - $this->centavos($current->amount);
                $current->change = sprintf('%d.%02d', intdiv($change, 100), $change % 100);
                $current->received_by = auth()->id();
                $current->paid_at = now('UTC');
            } else {
                $current->status = PaymentStatus::Waived;
                $current->waived_by = auth()->id();
                $current->waived_at = now('UTC');
                $current->waiver_reason = $reason;
            }

            $locked->payments()->save($current);
            $this->audit->log($received !== null ? 'payment.cash_confirmed' : 'payment.waived', $current, $before,
                ['status' => $current->status->value] + $current->only('amount', 'amount_received', 'change', 'service_request_id'));

            return $current;
        });
    }

    private function centavos(string $value): int
    {
        if (! preg_match('/\A([0-9]{1,10})(?:\.([0-9]{1,2}))?\z/', $value, $parts)) {
            throw ValidationException::withMessages(['amount_received' => 'Enter pesos with at most two decimal places.']);
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    private function lock(ServiceRequest $request): ServiceRequest
    {
        $locked = ServiceRequest::lockForUpdate()->findOrFail($request->id);
        if (! $this->eligible($locked)) {
            $this->stale();
        }

        return $locked;
    }

    private function eligible(ServiceRequest $request): bool
    {
        return in_array($request->status, [ServiceRequest::PENDING, ServiceRequest::PROCESSING], true)
            && ! $request->issuedDocuments()->exists();
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['payment' => 'This request or fee has changed. Refresh before continuing.']);
    }
}
