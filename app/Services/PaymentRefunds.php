<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\ServiceRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PaymentRefunds
{
    public function __construct(private XenditClient $client, private XenditPayments $gateway, private AuditLogger $audit) {}

    public function start(ServiceRequest $request, string $reference, string $reason, ?string $previous): Payment
    {
        $payment = DB::transaction(function () use ($request, $reference, $reason, $previous) {
            $locked = ServiceRequest::lockForUpdate()->findOrFail($request->id);
            $payment = $locked->payments()->latest('id')->lockForUpdate()->firstOrFail();
            if ($payment->reference_number !== $reference || ! $payment->hasReceipt()
                || $payment->refund_status === 'pending' || $payment->refund_reference !== $previous
                || $locked->issuedDocuments()->exists() || $payment->currency !== 'PHP' || blank($reason)) {
                throw ValidationException::withMessages(['payment' => 'Only an unrefunded, paid request without an issued document may be refunded. Refresh the request.']);
            }

            $cash = $payment->method === 'cash';
            if (! $cash && ! $this->client->configured()) {
                throw ValidationException::withMessages(['payment' => 'Xendit test configuration is unavailable.']);
            }
            $payment->refund_reference = 'REF-'.Str::ulid();
            $payment->xendit_refund_id = null;
            $payment->refund_reason = $reason;
            $payment->refunded_by = auth()->id();
            $payment->refund_status = $cash ? 'succeeded' : 'pending';
            if ($cash) {
                $payment->refunded_at = now('UTC');
                $payment->status = PaymentStatus::Refunded;
            }
            $payment->save();
            $this->audit->log($cash ? 'payment.cash_refunded' : 'payment.refund_requested', $payment, [], [
                'result' => $payment->refund_status, 'reference' => $payment->refund_reference, 'amount' => $payment->amount,
            ]);

            return $payment;
        });

        if ($payment->refund_status === 'pending') {
            // The committed reservation prevents another POST, even if this call times out.
            $result = $this->client->refund($payment);
            if (($result['status'] ?? null) === 'REJECTED') {
                $this->finish($payment, 'failed');
            } else {
                $this->reconcile($payment);
            }
        }

        return $payment->refresh();
    }

    public function reconcile(Payment $payment): void
    {
        if ($payment->refund_status !== 'pending' || ! $payment->xendit_payment_id) {
            return;
        }

        $records = $this->client->refunds($payment);
        foreach ($records ?? [] as $record) {
            if (! is_array($record) || ($record['reference_id'] ?? null) !== $payment->refund_reference
                || ($record['payment_id'] ?? null) !== $payment->xendit_payment_id
                || ($record['currency'] ?? null) !== 'PHP' || ! $this->gateway->sameAmount($payment, $record['amount'] ?? null)
                || ! is_string($record['refund_id'] ?? null) || ! Str::isUuid(substr($record['refund_id'], 4))
                || ! str_starts_with($record['refund_id'], 'rfd-')) {
                continue;
            }
            if (($record['status'] ?? null) === 'FAILED') {
                $this->finish($payment, 'failed', $record);

                return;
            }
            if (($record['status'] ?? null) === 'SUCCEEDED' && $this->gateway->timestamp($record['updated'] ?? null)) {
                $this->finish($payment, 'succeeded', $record);

                return;
            }
        }
        $this->audit->log('payment.refund_unconfirmed', $payment, [], ['result' => 'pending']);
    }

    private function finish(Payment $payment, string $result, array $record = []): void
    {
        DB::transaction(function () use ($payment, $result, $record) {
            $locked = Payment::lockForUpdate()->findOrFail($payment->id);
            if ($locked->refund_status !== 'pending' || $locked->refund_reference !== $payment->refund_reference
                || $locked->status !== PaymentStatus::Paid) {
                return;
            }
            $locked->refund_status = $result;
            $locked->xendit_refund_id = $record['refund_id'] ?? null;
            if ($result === 'succeeded') {
                $locked->status = PaymentStatus::Refunded;
                $locked->refunded_at = $this->gateway->timestamp($record['updated']);
            }
            $locked->save();
            $this->audit->log('payment.refund_'.$result, $locked, [], [
                'result' => $result, 'reference' => $locked->refund_reference, 'amount' => $locked->amount,
            ]);
        });
    }
}
