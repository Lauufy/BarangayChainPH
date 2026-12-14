<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class XenditClient
{
    public const METHODS = ['GCASH' => 'GCash', 'PAYMAYA' => 'Maya', 'CARDS' => 'Card', 'QRPH' => 'QR Ph'];

    public function configured(): bool
    {
        $key = config('services.xendit.secret_key');

        return is_string($key) && preg_match('/\Axnd_development_\S+\z/', $key)
            && is_string(config('services.xendit.webhook_token')) && filled(config('services.xendit.webhook_token'));
    }

    public function channels(): array
    {
        return array_values(array_intersect(array_keys(self::METHODS), config('services.xendit.channels', [])));
    }

    public function create(Payment $payment): ?array
    {
        $return = rtrim(config('app.url'), '/').route('citizen.payments.return', $payment, false);
        if (! $this->channels() || ! str_starts_with($return, 'https://')) {
            return null;
        }

        return $this->request('/sessions', [
            'reference_id' => $payment->reference_number,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'country' => 'PH',
            'currency' => 'PHP',
            'amount' => (float) $payment->amount,
            'allowed_payment_channels' => $this->channels(),
            'allow_save_payment_method' => 'DISABLED',
            'success_return_url' => $return,
            'cancel_return_url' => $return,
            'description' => 'Barangay service fee (TEST)',
        ]);
    }

    public function session(string $id): ?array
    {
        return preg_match('/\Aps-[a-zA-Z0-9-]{1,100}\z/', $id) ? $this->request('/sessions/'.$id) : null;
    }

    public function payment(string $id): ?array
    {
        return preg_match('/\Apy-[a-zA-Z0-9-]{1,100}\z/', $id) ? $this->request('/v3/payments/'.$id) : null;
    }

    public function paymentRequest(string $id): ?array
    {
        return preg_match('/\Apr-[a-zA-Z0-9-]{1,100}\z/', $id) ? $this->request('/v3/payment_requests/'.$id) : null;
    }

    public function cancel(string $id): void
    {
        if (preg_match('/\Aps-[a-zA-Z0-9-]{1,100}\z/', $id)) {
            $this->request('/sessions/'.$id.'/cancel', []);
        }
    }

    public function refund(Payment $payment): ?array
    {
        return $this->request('/v3/refunds', [
            'reference_id' => $payment->refund_reference,
            'payment_id' => $payment->xendit_payment_id,
            'amount' => (float) $payment->amount,
            'reason' => 'OTHERS',
        ]);
    }

    public function refunds(Payment $payment): ?array
    {
        return $this->request('/v3/refunds?payment_id='.rawurlencode($payment->xendit_payment_id));
    }

    private function request(string $path, ?array $body = null): ?array
    {
        if (! $this->configured()) {
            return null;
        }

        $http = Http::baseUrl('https://api.xendit.co')->acceptJson()
            ->withBasicAuth(config('services.xendit.secret_key'), '')
            ->withoutRedirecting()->connectTimeout(3)->timeout(7);
        if (str_starts_with($path, '/v3/')) {
            $http->withHeader('api-version', '2024-11-11');
        }

        try {
            // A timed-out POST can still have created a checkout. Never replay it.
            $response = $body === null ? $http->get($path) : $http->post($path, $body);
        } catch (ConnectionException) {
            return null;
        }

        if ($body !== null && in_array($response->status(), [400, 401, 403, 422], true)) {
            return ['status' => 'REJECTED'];
        }

        return $response->successful() && is_array($response->json()) ? $response->json() : null;
    }
}
