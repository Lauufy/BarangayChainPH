<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

final class PaymentReceiptController
{
    public function __invoke(Request $request, Payment $payment, AuditLogger $audit): Response
    {
        $user = $request->user();
        $allowed = $user->role === 'citizen'
            ? $payment->serviceRequest()->visibleToCitizen($user)->exists()
            : $user->hasPermission('payments.view');

        if (! $allowed || ! $payment->hasReceipt()) {
            $audit->log('payment.receipt_access_failed', $payment);
            abort(404);
        }

        try {
            $response = Pdf::loadView('payments.receipt', compact('payment'))
                ->setPaper('a5')->download('receipt-'.$payment->reference_number.'.pdf');
        } catch (Throwable $error) {
            $audit->log('payment.receipt_generation_failed', $payment);
            report($error);
            abort(503);
        }

        $audit->log('payment.receipt_generated', $payment);

        return $response;
    }
}
