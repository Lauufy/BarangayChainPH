<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PaymentReceipt
{
    public function available(Payment $payment): bool
    {
        return $payment->status === 'paid' && $payment->application?->payment_status === 'paid'
            && $payment->receipt_number && $payment->amount === $payment->application->total_due;
    }

    public function download(Payment $payment, User $actor, bool $print = false): Response
    {
        $application = $payment->application;
        abort_unless($actor->hasPermission('permits.payments') ||
            ($actor->role === 'citizen' && $payment->application()->visibleToCitizen($actor)->exists()), 404);
        abort_unless($this->available($payment), 404);
        $pdf = Pdf::loadView('payments.receipt', compact('payment', 'application'))->setPaper('a5');
        $filename = $payment->receipt_number.'.pdf';
        $response = $print ? $pdf->stream($filename) : $pdf->download($filename);
        $response->headers->set('Cache-Control', 'private, no-store');
        app(AuditLogger::class)->log('payment_receipt_generated', $payment, actor: $actor);

        return $response;
    }
}
