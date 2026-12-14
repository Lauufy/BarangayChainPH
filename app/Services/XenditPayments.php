<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\ServiceRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class XenditPayments
{
    public function __construct(private XenditClient $client, private AuditLogger $audit) {}

    public function checkout(Payment $payment): ?string
    {
        if (! $this->client->configured() || ! $this->client->channels() || ! str_starts_with(config('app.url'), 'https://')) {
            $this->audit->log('payment.checkout_failed', $payment, [], ['reason' => 'configuration']);
            throw ValidationException::withMessages(['payment' => 'Online payment is currently unavailable.']);
        }

        // Commit the reservation before contacting Xendit. Other requests can only resume it.
        [$attempt, $create] = DB::transaction(function () use ($payment) {
            $request = ServiceRequest::whereKey($payment->service_request_id)->lockForUpdate()->firstOrFail();
            $current = $request->payments()->latest('id')->lockForUpdate()->firstOrFail();
            if (! $current->is($payment) || ! in_array($request->status, [ServiceRequest::PENDING, ServiceRequest::PROCESSING], true)
                || $request->issuedDocuments()->exists() || $current->currency !== 'PHP' || $current->amount === '0.00') {
                abort(409);
            }

            if ($current->status === PaymentStatus::Pending) {
                return [$current, false];
            }

            if (in_array($current->status, [PaymentStatus::Expired, PaymentStatus::Failed], true)) {
                $current = new Payment;
                $current->service_request_id = $request->id;
                $current->amount = $payment->amount;
                $current->currency = 'PHP';
                $current->reference_number = 'PAY-'.Str::ulid();
            } elseif ($current->status !== PaymentStatus::Unpaid) {
                abort(409);
            }

            $current->status = PaymentStatus::Pending;
            $current->save();
            $this->audit->log('payment.checkout_reserved', $current, [], ['result' => 'pending']);

            return [$current, true];
        });

        $session = $create ? $this->client->create($attempt) : $this->client->session((string) $attempt->xendit_session_id);
        if ($create && ($session['status'] ?? null) === 'REJECTED') {
            $this->apply($attempt, null, PaymentStatus::Failed);

            return null;
        }

        $id = $session['payment_session_id'] ?? null;
        if (! is_string($id) || ! preg_match('/\Aps-[a-zA-Z0-9-]{1,100}\z/', $id)
            || ! $this->matches($attempt, $session) || ($session['status'] ?? null) !== 'ACTIVE'
            || ! $this->apply($attempt, $id, PaymentStatus::Pending, ['expires_at' => $this->timestamp($session['expires_at'] ?? null)])) {
            $this->audit->log('payment.checkout_unconfirmed', $attempt, [], ['result' => 'unknown']);

            return null;
        }

        $url = $session['payment_link_url'] ?? null;
        $channels = $session['allowed_payment_channels'] ?? null;
        if (! is_string($url) || ! preg_match('~\Ahttps://(?:xen\.to|(?:[a-z0-9-]+\.)*xendit\.co)/[^\s]+\z~i', $url)
            || ! is_array($channels) || ! $channels || array_diff($channels, $this->client->channels())) {
            $this->audit->log('payment.checkout_failed', $attempt, [], ['reason' => 'unexpected_checkout']);

            return null;
        }

        return $url;
    }

    public function cancelForSettlement(Payment $payment): bool
    {
        if (! $payment->xendit_session_id || ! $this->verify($payment, forCancellation: true)) {
            return false;
        }
        if ($payment->refresh()->status === PaymentStatus::Pending) {
            $this->audit->log('payment.checkout_cancel_requested', $payment, [], ['result' => 'pending']);
            $this->client->cancel($payment->xendit_session_id);
            if (! $this->verify($payment)) {
                return false;
            }
        }

        return in_array($payment->refresh()->status, [PaymentStatus::Expired, PaymentStatus::Failed], true);
    }

    public function verify(Payment $payment, ?string $candidate = null, bool $forCancellation = false): bool
    {
        $id = $payment->xendit_session_id ?? $candidate;
        if (! $id || ($candidate && $candidate !== $id)) {
            return false;
        }
        if ($payment->status !== PaymentStatus::Pending) {
            return $payment->xendit_session_id === $id;
        }

        $session = $this->client->session($id);
        if (($session['payment_session_id'] ?? null) !== $id || ! $this->matches($payment, $session)) {
            return $this->unconfirmed($payment);
        }

        $status = $session['status'] ?? null;
        if ($status === 'ACTIVE' && ! $forCancellation) {
            return $this->apply($payment, $id, PaymentStatus::Pending);
        }
        if (in_array($status, ['ACTIVE', 'EXPIRED', 'CANCELED'], true) && empty($session['payment_id'])) {
            // An expired link alone does not resolve an in-flight wallet or QR payment.
            $ids = array_filter([$session['latest_payment_request_id'] ?? null, $session['payment_request_id'] ?? null],
                fn ($value) => $value !== null);
            foreach (array_unique($ids, SORT_REGULAR) as $requestId) {
                $request = is_string($requestId) ? $this->client->paymentRequest($requestId) : null;
                if (($request['payment_request_id'] ?? null) !== $requestId
                    || ! in_array($request['status'] ?? null, ['FAILED', 'EXPIRED', 'CANCELED'], true)
                    || ! $this->matches($payment, $request, 'request_amount')) {
                    return $this->unconfirmed($payment);
                }
            }

            if ($status === 'ACTIVE') {
                return true;
            }

            return $this->apply($payment, $id, $status === 'EXPIRED' ? PaymentStatus::Expired : PaymentStatus::Failed);
        }

        $paymentId = $session['payment_id'] ?? null;
        if ($status !== 'COMPLETED' || ! is_string($paymentId)) {
            return $this->unconfirmed($payment);
        }
        $record = $this->client->payment($paymentId);
        $captures = $record['captures'] ?? [];
        $paidAt = $this->timestamp($captures[0]['capture_timestamp'] ?? null);
        $channel = $record['channel_code'] ?? null;
        $method = is_string($channel) ? (XenditClient::METHODS[$channel] ?? null) : null;
        if (($record['payment_id'] ?? null) !== $paymentId || ($record['status'] ?? null) !== 'SUCCEEDED'
            || (isset($session['payment_request_id']) && ($record['payment_request_id'] ?? null) !== $session['payment_request_id'])
            || ! $this->matches($payment, $record, 'request_amount') || ! $method || ! $paidAt
            || ! is_array($captures) || count($captures) !== 1
            || ! $this->sameAmount($payment, $captures[0]['capture_amount'] ?? null)) {
            return $this->unconfirmed($payment);
        }

        return $this->apply($payment, $id, PaymentStatus::Paid, [
            'xendit_payment_id' => $paymentId, 'method' => $method, 'paid_at' => $paidAt,
        ]);
    }

    private function matches(Payment $payment, array $data, string $amount = 'amount'): bool
    {
        return ($data['reference_id'] ?? null) === $payment->reference_number
            && ($data['currency'] ?? null) === 'PHP' && $payment->currency === 'PHP'
            && $this->sameAmount($payment, $data[$amount] ?? null);
    }

    public function sameAmount(Payment $payment, mixed $value): bool
    {
        if (! is_numeric($value) || ! preg_match('/\A(\d{1,10})(?:\.(\d{1,2}))?\z/', (string) $value, $parts)) {
            return false;
        }

        return $payment->amount === $parts[1].'.'.str_pad($parts[2] ?? '', 2, '0');
    }

    public function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)\z/', $value)) {
            return null;
        }

        try {
            $timestamp = CarbonImmutable::parse($value);

            return empty(CarbonImmutable::getLastErrors()['warning_count']) ? $timestamp->utc() : null;
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function unconfirmed(Payment $payment): bool
    {
        $this->audit->log('payment.verification_failed', $payment, [], ['result' => 'unknown']);

        return false;
    }

    private function apply(Payment $payment, ?string $id, PaymentStatus $status, array $fields = []): bool
    {
        return DB::transaction(function () use ($payment, $id, $status, $fields) {
            $locked = Payment::lockForUpdate()->findOrFail($payment->id);
            if (($locked->xendit_session_id && $locked->xendit_session_id !== $id)
                || $locked->amount !== $payment->amount || $locked->reference_number !== $payment->reference_number
                || $locked->currency !== 'PHP') {
                return false;
            }
            if ($locked->status !== PaymentStatus::Pending) {
                return $locked->status === $status && $locked->xendit_session_id === $id;
            }

            $locked->forceFill($fields + ['status' => $status, 'xendit_session_id' => $id]);
            if ($locked->isDirty()) {
                $locked->save();
                $this->audit->log('payment.'.$status->value, $locked, ['status' => 'pending'], [
                    'result' => $status->value, 'method' => $locked->method, 'amount' => $locked->amount,
                ]);
            }

            return true;
        });
    }
}
