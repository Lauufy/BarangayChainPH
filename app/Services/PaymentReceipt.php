<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PaymentReceipt
{
    public function download(Payment $payment, User $actor): Response
    {
        $application = $payment->application;
        abort_unless($actor->hasPermission('permits.payments') ||
            ($actor->role === 'citizen' && $payment->application()->visibleToCitizen($actor)->exists()), 404);
        abort_unless($payment->status === 'paid' && $application->payment_status === 'paid'
            && $payment->receipt_number && $payment->amount === $application->total_due, 404);
        $response = Pdf::loadView('payments.receipt', compact('payment', 'application'))
            ->setPaper('a5')->download($payment->receipt_number.'.pdf');
        $response->headers->set('Cache-Control', 'private, no-store');
        app(AuditLogger::class)->log('payment_receipt_generated', $payment, actor: $actor);

        return $response;
    }
}
