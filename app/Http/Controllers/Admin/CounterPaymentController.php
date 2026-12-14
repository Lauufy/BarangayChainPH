<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\ServiceFee;
use App\Models\ServiceRequest;
use App\Services\AuditLogger;
use App\Services\CounterPayments;
use App\Services\PaymentRefunds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class CounterPaymentController implements HasMiddleware
{
    public function __construct(private CounterPayments $counter, private PaymentRefunds $refunds, private AuditLogger $audit) {}

    public static function middleware(): array
    {
        return [static function (Request $request, \Closure $next) {
            $response = $next($request);
            $subject = $request->route('serviceRequest');
            if ($subject instanceof ServiceRequest && ($response->exception ?? null) instanceof ValidationException) {
                app(AuditLogger::class)->log('payment.counter_validation_failed', $subject, [], [
                    'operation' => $request->route()->getActionMethod(),
                    'fields' => array_keys($response->exception->errors()),
                ]);
            }

            return $response;
        }];
    }

    public function index(Request $request): View
    {
        $reference = $request->validate(['reference' => ['nullable', 'string', 'max:100']])['reference'] ?? null;
        $application = $reference ? ServiceRequest::where('reference_number', $reference)->first() : null;
        $payment = $application?->latestPayment;
        $fee = $application && ! $payment ? ServiceFee::where('service_type', $application->service_type)->first() : null;
        if ($reference) {
            $this->audit->log($application ? 'payment.counter_viewed' : 'payment.lookup_failed', $application);
        }

        return view('admin.payments.counter', compact('reference', 'application', 'payment', 'fee'));
    }

    public function assign(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('payments.confirm-cash') || $request->user()->hasPermission('payments.waive'), 403);
        $data = $request->validate(['quoted' => ['required', 'string', 'max:13'], 'confirmed' => ['accepted']]);
        $this->counter->assign($serviceRequest, $data['quoted']);

        return $this->back($serviceRequest)->with('success', 'The configured fee has been assigned.');
    }

    public function cash(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $this->validated($request, 'amount_received', 13);
        $payment = $this->counter->settle($serviceRequest, $data['reference_number'], $data['amount_received'], null);

        return $this->back($serviceRequest)->with('cash_receipt', $payment->reference_number);
    }

    public function waive(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $this->validated($request, 'waiver_reason');
        $this->counter->settle($serviceRequest, $data['reference_number'], null, $data['waiver_reason']);

        return $this->back($serviceRequest)->with('success', 'The service fee was waived.');
    }

    public function refund(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $this->validated($request, 'refund_reason');
        $payment = $this->refunds->start($serviceRequest, $data['reference_number'], $data['refund_reason'], $data['previous'] ?? null);

        return $this->refundResult($serviceRequest, $payment);
    }

    public function checkRefund(ServiceRequest $serviceRequest): RedirectResponse
    {
        $payment = $serviceRequest->payments()->latest('id')->firstOrFail();
        abort_unless($payment->refund_status === 'pending', 409);
        $this->refunds->reconcile($payment);

        return $this->refundResult($serviceRequest, $payment->refresh());
    }

    private function validated(Request $request, string $field, int $max = 500): array
    {
        return $request->validate([
            'reference_number' => ['required', 'string', 'max:64'],
            'confirmed' => ['accepted'],
            'previous' => ['nullable', 'string', 'max:64'],
            $field => ['required', 'string', 'max:'.$max],
        ]);
    }

    private function refundResult(ServiceRequest $request, Payment $payment): RedirectResponse
    {
        $back = $this->back($request);

        return match (true) {
            $payment->status === PaymentStatus::Refunded => $back->with('success', 'Full refund confirmed.'),
            $payment->refund_status === 'failed' => $back->with('error', 'Xendit rejected the refund. The payment remains paid.'),
            default => $back->with('warning', 'Refund is being verified. Do not issue another refund.'),
        };
    }

    private function back(ServiceRequest $request): RedirectResponse
    {
        return to_route('admin.payments.counter', ['reference' => $request->reference_number]);
    }
}
