<?php

namespace App\Http\Controllers\Citizen;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\AuditLogger;
use App\Services\XenditPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PaymentController
{
    public function __construct(private XenditPayments $gateway, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $payments = Payment::whereHas('serviceRequest', fn ($query) => $query->visibleToCitizen($request->user()))
            ->with('serviceRequest')->latest('id')->paginate(10);
        $this->audit->log('payment.history_viewed', $request->user());

        return view('citizen.payments.index', compact('payments'));
    }

    public function checkout(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorize($request, $payment);
        $link = $this->gateway->checkout($payment);
        if ($link) {
            return redirect()->away($link);
        }

        return back()->with('warning', 'Checkout could not be opened. Refresh payment status before trying again.');
    }

    public function returned(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorize($request, $payment);
        $this->verify($payment);

        return to_route('citizen.applications.show', $payment->service_request_id)
            ->with('payment_reference', $payment->reference_number)
            ->with('payment_status', $payment->status->value);
    }

    public function refresh(Request $request, Payment $payment): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return $this->returned($request, $payment);
        }

        $this->authorize($request, $payment);
        $this->verify($payment);

        return response()->json($payment->only('reference_number', 'status'));
    }

    private function verify(Payment $payment): void
    {
        $this->audit->log('payment.status_requested', $payment);
        if ($payment->status === PaymentStatus::Pending) {
            $this->gateway->verify($payment);
            $payment->refresh();
        }
    }

    private function authorize(Request $request, Payment $payment): void
    {
        abort_unless($payment->serviceRequest()->visibleToCitizen($request->user())->exists(), 404);
    }
}
