<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Services\AuditLogger;
use App\Services\XenditPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class XenditWebhookController
{
    public function __invoke(Request $request, AuditLogger $audit, XenditPayments $gateway): JsonResponse
    {
        $expected = config('services.xendit.webhook_token');
        $token = $request->header('x-callback-token');
        if (! is_string($expected) || blank($expected) || ! is_string($token) || ! hash_equals($expected, $token)) {
            $audit->log('payment.webhook_auth_failed', null);

            return response()->json(['accepted' => false], 401);
        }

        return $audit->withinBackgroundExecution(function () use ($request, $audit, $gateway) {
            $type = $request->json('event');
            $id = $request->json('data.payment_session_id');
            $reference = $request->json('data.reference_id');
            if (! in_array($type, ['payment_session.completed', 'payment_session.expired'], true)
                || ! is_string($id) || ! preg_match('/\Aps-[a-zA-Z0-9-]{1,100}\z/', $id)
                || ! is_string($reference) || strlen($reference) > 64) {
                $audit->log('payment.webhook_validation_failed', null);

                return response()->json(['accepted' => false], 422);
            }

            $payment = Payment::where('reference_number', $reference)->first();
            if (! $payment || ($payment->xendit_session_id && $payment->xendit_session_id !== $id)) {
                $audit->log('payment.webhook_match_failed', $payment);

                return response()->json(['accepted' => false], 409);
            }

            $event = PaymentWebhookEvent::firstOrCreate(['event_key' => hash('sha256', $id.'|'.$type)], [
                'event_type' => $type, 'payment_id' => $payment->id,
            ]);
            if ($event->payment_id !== $payment->id) {
                return response()->json(['accepted' => false], 409);
            }
            if ($event->processed_at) {
                $audit->log('payment.webhook_duplicate', $payment);

                return response()->json(['accepted' => true]);
            }

            if (! $gateway->verify($payment, $id) || $payment->refresh()->status === PaymentStatus::Pending) {
                $audit->log('payment.webhook_deferred', $payment, [], ['result' => 'pending']);

                return response()->json(['accepted' => false], 503);
            }

            DB::transaction(function () use ($event, $audit, $payment) {
                $updated = PaymentWebhookEvent::whereKey($event->id)->whereNull('processed_at')
                    ->update(['outcome' => $payment->status->value, 'processed_at' => now('UTC')->format('Y-m-d H:i:sP')]);
                $audit->log($updated ? 'payment.webhook_processed' : 'payment.webhook_duplicate', $payment);
            });

            return response()->json(['accepted' => true]);
        });
    }
}
