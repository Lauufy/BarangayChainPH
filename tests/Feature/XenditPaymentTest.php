<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Jobs\ReconcileXenditPayment;
use App\Models\Payment;
use App\Models\ServiceFee;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class XenditPaymentTest extends TestCase
{
    use RefreshDatabase;

    private Payment $payment;
    private User $owner;
    private const SESSION = 'https://api.xendit.co/sessions/ps-example';
    private const PAYMENT = 'https://api.xendit.co/v3/payments/py-example';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'app.url' => 'https://example.test',
            'services.xendit.secret_key' => 'xnd_development_test',
            'services.xendit.webhook_token' => 'test-token',
            'services.xendit.channels' => ['GCASH', 'OTHER'],
        ]);
        $this->owner = User::factory()->create(['role' => 'citizen']);
        $request = ServiceRequest::factory()->for($this->owner, 'user')->create();
        ServiceFee::create(['service_type' => $request->service_type, 'amount' => '125.25', 'updated_by' => $this->owner->id]);
        $this->payment = app(PaymentService::class)->initialize($request);
    }

    private function pending(): void
    {
        $this->payment->forceFill(['status' => PaymentStatus::Pending, 'xendit_session_id' => 'ps-example'])->save();
    }

    public function test_browser_return_and_refresh_show_only_server_verified_details(): void
    {
        $this->pending();
        Http::fake([self::SESSION => Http::sequence()->push($this->sessionData('ACTIVE'))->push($this->sessionData()),
            self::PAYMENT => Http::response($this->captured())]);
        $this->actingAs($this->owner)->followingRedirects()
            ->get(route('citizen.payments.return', $this->payment).'?status=paid')
            ->assertOk()->assertSee('id="payment-result"', false)->assertSee('Refresh status')
            ->assertDontSee('Payment Successful')->assertDontSee('Download Receipt');
        $this->followingRedirects()->post(route('citizen.payments.refresh', $this->payment))
            ->assertOk()->assertSee('Payment Successful')->assertSee('Download Receipt')
            ->assertSee('GCash')->assertSee('Dec 14, 2026 9:23 AM')->assertSee('₱125.25')
            ->assertSee('Barangay Clearance')->assertSee($this->payment->reference_number);
    }

    public function test_receipt_is_private_and_history_only_lists_owned_payments(): void
    {
        $this->pending();
        $url = route('payments.receipt', $this->payment);
        $this->actingAs($this->owner)->getJson($url)->assertNotFound();
        $this->payment->forceFill(['status' => PaymentStatus::Paid, 'paid_at' => now('UTC'),
            'method' => 'GCash', 'xendit_payment_id' => 'py-example'])->save();
        $this->get(route('citizen.payments.index'))->assertOk()->assertSee($this->payment->reference_number)
            ->assertSee('Download Receipt')->assertSee('TEST');
        $this->assertStringContainsString('TEST', view('payments.receipt', ['payment' => $this->payment])->render());
        $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('receipt-'.$this->payment->reference_number.'.pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        $this->actingAs(User::factory()->create(['role' => 'citizen']))->get(route('citizen.payments.index'))
            ->assertOk()->assertDontSee($this->payment->reference_number);
        $this->getJson($url)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]))->getJson($url)->assertNotFound();
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['payments.view']]);
        $this->actingAs($staff)->get($url)->assertOk()->assertDownload();
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.receipt_generated', 'user_id' => $staff->id]);
    }

    public function test_pending_and_paid_payments_block_cancellation_and_rejection(): void
    {
        $application = $this->payment->serviceRequest;
        $admin = User::factory()->create(['role' => 'admin']);
        $this->pending();
        foreach ([PaymentStatus::Pending, PaymentStatus::Paid] as $status) {
            if ($status === PaymentStatus::Paid) {
                $this->payment->forceFill(['status' => $status, 'paid_at' => now('UTC'), 'method' => 'GCash',
                    'xendit_payment_id' => 'py-example'])->save();
            }
            $application->update(['status' => ServiceRequest::PENDING]);
            $this->actingAs($this->owner)->post(route('citizen.applications.cancel', $application),
                ['cancellation_reason' => 'No longer needed'])->assertSessionHas('warning');
            $this->assertSame(ServiceRequest::PENDING, $application->refresh()->status);
            $application->update(['status' => ServiceRequest::PROCESSING, 'processed_by' => $admin->id]);
            $this->actingAs($admin)->post(route('admin.permits.reject', $application),
                ['rejection_reason' => 'Incomplete documents'])->assertSessionHasErrors('rejection_reason');
            $this->assertSame(ServiceRequest::PROCESSING, $application->refresh()->status);
            $this->assertDatabaseHas('audit_logs', ['action' => 'payment.rejection_blocked', 'user_id' => $admin->id]);
        }
    }

    public function test_verified_expiry_restores_cancellation_and_blocks_new_checkout_after_cancellation(): void
    {
        $this->pending();
        Http::fake([self::SESSION => Http::response($this->sessionData('EXPIRED'))]);
        $this->webhook('test-token', 'expired')->assertOk();
        $application = $this->payment->serviceRequest;
        $this->actingAs($this->owner)->post(route('citizen.applications.cancel', $application),
            ['cancellation_reason' => 'No longer needed'])->assertSessionHas('success');
        $this->assertSame(ServiceRequest::CANCELLED, $application->refresh()->status);
        $this->postJson(route('citizen.payments.checkout', $this->payment))->assertStatus(409);
        Http::assertSentCount(1);
    }

    private function sessionData(string $status = 'COMPLETED'): array
    {
        return [
            'payment_session_id' => 'ps-example', 'reference_id' => $this->payment->reference_number,
            'amount' => 125.25, 'currency' => 'PHP', 'status' => $status,
            'payment_id' => $status === 'COMPLETED' ? 'py-example' : null,
            'allowed_payment_channels' => ['GCASH'], 'payment_link_url' => 'https://xen.to/example',
        ];
    }

    private function captured(): array
    {
        return [
            'payment_id' => 'py-example', 'status' => 'SUCCEEDED', 'request_amount' => 125.25,
            'currency' => 'PHP', 'channel_code' => 'GCASH', 'reference_id' => $this->payment->reference_number,
            'captures' => [['capture_amount' => 125.25, 'capture_timestamp' => '2026-12-14T01:23:45Z']],
        ];
    }

    private function webhook(string $token = 'test-token', string $event = 'completed'): TestResponse
    {
        return $this->postJson('/webhooks/xendit', [
            'event' => 'payment_session.'.$event, 'data' => $this->sessionData(),
        ], ['x-callback-token' => $token]);
    }

    private function checkout(): TestResponse
    {
        return $this->actingAs($this->owner)->post(route('citizen.payments.checkout', $this->payment), ['amount' => 1]);
    }

    public function test_checkout_uses_snapshot_and_resumes_without_creating_twice(): void
    {
        Http::fake(['https://api.xendit.co/sessions' => Http::response($this->sessionData('ACTIVE')),
            self::SESSION => Http::response($this->sessionData('ACTIVE'))]);
        $this->checkout()->assertRedirect('https://xen.to/example');
        $this->checkout()->assertRedirect('https://xen.to/example');
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['amount'] === 125.25
            && $request['allowed_payment_channels'] === ['GCASH'] && $request['mode'] === 'PAYMENT_LINK'
            && $request['reference_id'] === $this->payment->reference_number
            && $request['success_return_url'] === 'https://example.test/citizen/payments/'.$this->payment->id.'/return');
        $this->assertSame(PaymentStatus::Pending, $this->payment->refresh()->status);
    }

    public function test_successful_capture_and_duplicate_callback(): void
    {
        $this->pending();
        Http::fake([self::SESSION => Http::response($this->sessionData()), self::PAYMENT => Http::response($this->captured())]);
        $this->webhook()->assertOk();
        $this->webhook()->assertOk();
        Http::assertSentCount(2);
        $this->assertDatabaseCount('payment_webhook_events', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.paid', 'actor_type' => 'system', 'user_id' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.webhook_duplicate']);
        $this->assertSame(PaymentStatus::Paid, $this->payment->refresh()->status);
        $this->assertSame('GCash', $this->payment->method);
        $this->assertSame('2026-12-14 01:23:45', $this->payment->paid_at->utc()->toDateTimeString());
    }

    public function test_expiry_comes_from_server(): void
    {
        $this->pending();
        Http::fake([self::SESSION => Http::response($this->sessionData('EXPIRED'))]);
        $this->webhook('test-token', 'expired')->assertOk();
        $this->assertSame(PaymentStatus::Expired, $this->payment->refresh()->status);
    }

    public function test_expired_link_with_in_flight_payment_cannot_be_replaced(): void
    {
        $this->pending();
        $session = $this->sessionData('EXPIRED') + ['latest_payment_request_id' => 'pr-example'];
        Http::fake([self::SESSION => Http::response($session),
            'https://api.xendit.co/v3/payment_requests/pr-example' => Http::response([
                'payment_request_id' => 'pr-example', 'status' => 'PENDING',
            ])]);
        $this->webhook('test-token', 'expired')->assertStatus(503);
        $this->checkout()->assertSessionHas('warning');
        $this->assertSame(PaymentStatus::Pending, $this->payment->refresh()->status);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_untrusted_checkout_url_is_never_followed(): void
    {
        Http::fake(['https://api.xendit.co/sessions' => Http::response(
            ['payment_link_url' => 'https://xen.to.example.org/test'] + $this->sessionData('ACTIVE')
        )]);
        $this->checkout()->assertSessionHas('warning');
        $this->assertSame('ps-example', $this->payment->refresh()->xendit_session_id);
    }

    public function test_owner_refresh_checks_session_amount_and_cannot_reopen_paid_payment(): void
    {
        $this->pending();
        Http::fake([self::SESSION => Http::sequence()->push(['amount' => 5] + $this->sessionData())->push($this->sessionData()),
            self::PAYMENT => Http::response($this->captured())]);
        $url = route('citizen.payments.refresh', $this->payment);
        $this->actingAs($this->owner)->postJson($url)->assertJsonPath('status', 'pending');
        $this->postJson($url)->assertJsonPath('status', 'paid');
        $this->postJson(route('citizen.payments.checkout', $this->payment))->assertStatus(409);
        Http::assertSentCount(3);
    }

    public function test_rejected_creation_is_failed(): void
    {
        Http::fake(['https://api.xendit.co/sessions' => Http::response([], 400)]);
        $this->checkout()->assertSessionHas('warning');
        $this->assertSame(PaymentStatus::Failed, $this->payment->refresh()->status);
    }

    public function test_invalid_token_cannot_trigger_lookup(): void
    {
        $this->pending();
        Http::fake();
        $this->webhook('bad')->assertUnauthorized();
        $this->assertDatabaseCount('payment_webhook_events', 0);
        Http::assertNothingSent();
    }

    public function test_mismatched_capture_reference_currency_and_status_are_retryable(): void
    {
        $this->pending();
        $sequence = Http::sequence();
        foreach ([
            ['request_amount' => 100], ['currency' => 'USD'], ['reference_id' => 'another'],
            ['status' => 'FAILED'], ['payment_id' => 'py-other'], ['captures' => []],
            ['captures' => [['capture_amount' => 1, 'capture_timestamp' => '2026-12-14T01:23:45Z']]],
        ] as $override) {
            $sequence->push($override + $this->captured());
        }
        $sequence->push($this->captured());
        Http::fake([self::SESSION => Http::response($this->sessionData()), self::PAYMENT => $sequence]);
        for ($i = 0; $i < 7; $i++) {
            $this->webhook()->assertStatus(503);
            $this->assertSame(PaymentStatus::Pending, $this->payment->refresh()->status);
        }
        $this->webhook()->assertOk();
        $this->assertSame(PaymentStatus::Paid, $this->payment->refresh()->status);
    }

    public function test_return_does_not_trust_query_and_job_can_reconcile(): void
    {
        $this->pending();
        Http::fake([self::SESSION => Http::sequence()->push($this->sessionData('ACTIVE'))->push($this->sessionData()),
            self::PAYMENT => Http::response($this->captured())]);
        $this->actingAs($this->owner)->get(route('citizen.payments.return', $this->payment).'?status=paid')
            ->assertSessionHas('payment_status', 'pending');
        $this->app->call([new ReconcileXenditPayment($this->payment->id), 'handle']);
        $this->assertSame(PaymentStatus::Paid, $this->payment->refresh()->status);
    }

    public function test_other_citizens_cannot_checkout_or_refresh(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create(['role' => 'citizen']));
        $this->postJson(route('citizen.payments.checkout', $this->payment))->assertNotFound();
        $this->postJson(route('citizen.payments.refresh', $this->payment))->assertNotFound();
        $this->getJson(route('citizen.payments.return', $this->payment))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_unknown_creation_result_blocks_second_post_and_verified_webhook_recovers(): void
    {
        $creates = 0;
        Http::fake(['https://api.xendit.co/sessions' => function ($request) use (&$creates) {
            $creates++;

            return Http::failedConnection()($request);
        },
            self::SESSION => Http::response($this->sessionData()), self::PAYMENT => Http::response($this->captured())]);
        $this->checkout()->assertSessionHas('warning');
        $this->checkout()->assertSessionHas('warning');
        $this->assertSame(1, $creates);
        $this->assertSame(PaymentStatus::Pending, $this->payment->refresh()->status);
        $this->webhook()->assertOk();
        $this->assertSame(PaymentStatus::Paid, $this->payment->refresh()->status);
    }

    public function test_production_key_and_empty_channels_disable_checkout(): void
    {
        Http::fake();
        config(['services.xendit.secret_key' => 'xnd_production_example']);
        $this->checkout()->assertSessionHasErrors('payment');
        config(['services.xendit.secret_key' => 'xnd_development_test', 'services.xendit.channels' => []]);
        $this->checkout()->assertSessionHasErrors('payment');
        Http::assertNothingSent();
    }
}
