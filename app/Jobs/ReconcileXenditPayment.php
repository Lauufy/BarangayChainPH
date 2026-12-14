<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\AuditLogger;
use App\Services\XenditPayments;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ReconcileXenditPayment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(public int $paymentId) {}

    public function uniqueId(): string
    {
        return (string) $this->paymentId;
    }

    public function handle(XenditPayments $gateway, AuditLogger $audit): void
    {
        $audit->withinBackgroundExecution(function () use ($gateway, $audit) {
            $payment = Payment::find($this->paymentId);
            if ($payment?->refund_status === 'pending') {
                app(\App\Services\PaymentRefunds::class)->reconcile($payment);

                return;
            }
            if ($payment?->status === PaymentStatus::Pending && $payment->xendit_session_id) {
                $audit->log('payment.reconciliation_started', $payment, [], ['result' => 'pending']);
                $gateway->verify($payment);
            }
        });
    }
}
