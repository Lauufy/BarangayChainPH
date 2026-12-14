<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentRequired;
use App\Models\Payment;
use App\Models\ServiceFee;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentIssuer;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CounterPaymentTest extends TestCase
{
    use RefreshDatabase;

    private ServiceRequest $application;
    private Payment $payment;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.xendit.secret_key' => 'xnd_development_test', 'services.xendit.webhook_token' => 'token']);
        $this->staff = User::factory()->create(['role' => 'staff', 'permissions' => [
            'payments.view', 'payments.confirm-cash', 'payments.waive', 'payments.refund',
        ]]);
        $this->actingAs($this->staff);
        $this->application = ServiceRequest::factory()->create(['user_id' => null, 'submission_channel' => 'walk_in']);
        ServiceFee::create(['service_type' => $this->application->service_type, 'amount' => '120.35', 'updated_by' => $this->staff->id]);
        $this->payment = app(PaymentService::class)->initialize($this->application);
    }

    private function action(string $name, array $data = [])
    {
        return $this->post(route('admin.payments.counter.'.$name, $this->application), $data + [
            'reference_number' => $this->payment->reference_number, 'confirmed' => '1',
        ]);
    }

    public function test_cash_change_receipt_and_duplicate_guard(): void
    {
        $this->get(route('admin.payments.counter', ['reference' => $this->application->reference_number]))
            ->assertOk()->assertSee('Confirm cash payment');
        $result = $this->action('cash', ['amount_received' => '200', 'change' => 999, 'received_by' => 999])
            ->assertSessionHas('cash_receipt');
        $this->followRedirects($result)->assertSee('Payment Successful')->assertSee('₱79.65')->assertSee('Download Receipt');
        $this->assertSame('79.65', $this->payment->refresh()->change);
        $this->assertSame($this->staff->id, $this->payment->received_by);
        $this->assertTrue($this->application->paymentCleared());
        $this->assertSame('cash', $this->payment->method);
        $this->get(route('payments.receipt', $this->payment))->assertDownload();
        $this->assertStringNotContainsString('TEST', view('payments.receipt', ['payment' => $this->payment])->render());
        $this->action('cash', ['amount_received' => '200'])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.cash_confirmed', 'user_id' => $this->staff->id]);
    }

    public function test_validation_permissions_and_waiver(): void
    {
        foreach (['120.34', '-50', '1e5', '120.355'] as $value) {
            $this->action('cash', ['amount_received' => $value])->assertSessionHasErrors('amount_received');
        }
        $this->action('cash', ['amount_received' => '200', 'confirmed' => 0])->assertSessionHasErrors('confirmed');
        $this->action('waive', ['waiver_reason' => ' '])->assertSessionHasErrors('waiver_reason');
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.counter_validation_failed', 'user_id' => $this->staff->id]);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['payments.view']]));
        foreach (['cash', 'waive', 'refund', 'assign'] as $action) {
            $this->postJson(route('admin.payments.counter.'.$action, $this->application))->assertForbidden();
        }
        $this->assertSame(PaymentStatus::Unpaid, $this->payment->refresh()->status);
        $this->actingAs($this->staff);
        $this->action('waive', ['waiver_reason' => 'Approved exemption'])->assertSessionHas('success');
        $this->assertSame(PaymentStatus::Waived, $this->payment->refresh()->status);
        $this->assertSame($this->staff->id, $this->payment->waived_by);
        $this->assertSame('Approved exemption', $this->payment->waiver_reason);
    }

    private function pending(): array
    {
        $this->payment->forceFill(['xendit_session_id' => 'ps-test', 'status' => PaymentStatus::Pending])->save();

        return ['payment_session_id' => 'ps-test', 'reference_id' => $this->payment->reference_number,
            'amount' => 120.35, 'currency' => 'PHP'];
    }

    public function test_pending_session_must_be_canceled_and_reverified_before_collecting(): void
    {
        $session = $this->pending();
        Http::fake(['*/sessions/ps-test' => Http::sequence()->push($session + ['status' => 'ACTIVE'])
            ->push($session + ['status' => 'CANCELED']), '*/sessions/ps-test/cancel' => Http::response([])]);
        $this->action('cash', ['amount_received' => '120.35'])->assertSessionHas('cash_receipt');
        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/cancel'));
        $this->assertSame(PaymentStatus::Failed, $this->payment->refresh()->status);
        $this->assertSame('0.00', $this->application->latestPayment->change);
        $this->assertSame(PaymentStatus::Paid, $this->application->latestPayment->status);
    }

    public function test_uncertain_cancellation_blocks_cash(): void
    {
        $session = $this->pending();
        Http::fake(['*/sessions/ps-test' => Http::response($session + ['status' => 'ACTIVE']),
            '*/cancel' => Http::failedConnection()]);
        $this->action('cash', ['amount_received' => '150'])->assertSessionHasErrors('payment');
        $this->assertSame(PaymentStatus::Pending, $this->payment->refresh()->status);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_capture_during_cancellation_wins_and_no_cash_is_recorded(): void
    {
        $session = $this->pending();
        Http::fake([
            '*/sessions/ps-test' => Http::sequence()->push($session + ['status' => 'ACTIVE'])
                ->push($session + ['status' => 'COMPLETED', 'payment_id' => 'py-test']),
            '*/cancel' => Http::response([], 409),
            '*/payments/py-test' => Http::response([
                'payment_id' => 'py-test', 'reference_id' => $this->payment->reference_number,
                'request_amount' => 120.35, 'currency' => 'PHP', 'channel_code' => 'GCASH', 'status' => 'SUCCEEDED',
                'captures' => [['capture_amount' => 120.35, 'capture_timestamp' => '2026-12-14T01:02:03Z']],
            ]),
        ]);
        $this->action('cash', ['amount_received' => '200'])->assertSessionHasErrors('payment');
        $this->assertSame('GCash', $this->payment->refresh()->method);
        $this->assertNull($this->payment->received_by);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_waiver_cannot_cancel_in_flight_wallet_payment(): void
    {
        $session = $this->pending();
        Http::fake([
            '*/sessions/ps-test' => Http::response($session + ['status' => 'ACTIVE', 'latest_payment_request_id' => 'pr-test']),
            '*/payment_requests/pr-test' => Http::response(['payment_request_id' => 'pr-test', 'status' => 'PENDING']),
        ]);
        $this->action('waive', ['waiver_reason' => 'Fee exemption'])->assertSessionHasErrors('payment');
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
        $this->assertSame(PaymentStatus::Pending, $this->payment->refresh()->status);
    }

    public function test_an_issued_document_cannot_be_refunded(): void
    {
        $this->action('cash', ['amount_received' => '150'])->assertSessionHas('cash_receipt');
        $document = \App\Models\IssuedDocument::factory()->for($this->application)->create();
        $this->action('refund', ['refund_reason' => 'Withdrawal'])->assertSessionHasErrors('payment');
        $this->assertSame(PaymentStatus::Paid, $this->payment->refresh()->status);
        $this->assertNull($document->refresh()->revoked_at);
    }

    public function test_a_pending_refund_blocks_the_issuance_transaction(): void
    {
        $this->application->update(['status' => ServiceRequest::PROCESSING]);
        $this->payment->forceFill(['status' => PaymentStatus::Paid, 'paid_at' => now(), 'method' => 'GCash',
            'xendit_payment_id' => 'py-test', 'refund_status' => 'pending'])->save();
        $this->expectException(PaymentRequired::class);
        app(DocumentIssuer::class)->issue($this->application);
    }

    public function test_legacy_reissue_requires_settlement_and_preserves_original(): void
    {
        $legacy = ServiceRequest::factory()->create(['status' => ServiceRequest::APPROVED]);
        $document = \App\Models\IssuedDocument::factory()->for($legacy)->create();
        try {
            app(DocumentIssuer::class)->reissue($legacy);
            $this->fail('Reissue must require payment clearance.');
        } catch (PaymentRequired) {
            $this->assertNull($document->refresh()->revoked_at);
            $this->assertSame(1, $legacy->issuedDocuments()->count());
        }
    }

    public function test_cash_refund_is_full_and_cannot_repeat(): void
    {
        $this->action('cash', ['amount_received' => '200'])->assertSessionHas('cash_receipt');
        $this->action('refund', ['refund_reason' => 'Request withdrawn'])->assertSessionHas('success');
        $this->assertSame(PaymentStatus::Refunded, $this->payment->refresh()->status);
        $this->assertFalse($this->application->paymentCleared());
        $this->action('refund', ['refund_reason' => 'Request withdrawn'])->assertSessionHasErrors('payment');
        $this->assertNotNull($this->payment->refunded_at);
    }

    public function test_uncertain_online_refund_reconciles_without_another_post(): void
    {
        $this->payment->forceFill(['status' => PaymentStatus::Paid, 'paid_at' => now(), 'method' => 'GCash',
            'xendit_payment_id' => 'py-test'])->save();
        $posts = 0;
        $lookups = 0;
        Http::fake(function ($request) use (&$posts, &$lookups) {
            if ($request->method() === 'POST') {
                $posts++;
                return Http::response([], 503);
            }

            return Http::response([[
                'refund_id' => 'rfd-1402feb0-8b79-85ae-9d1e-e69394d3949c',
                'payment_id' => 'py-test', 'reference_id' => $this->payment->refresh()->refund_reference,
                'currency' => 'PHP', 'amount' => ++$lookups === 1 ? 1 : 120.35,
                'status' => 'SUCCEEDED', 'updated' => '2026-12-14T01:02:03Z',
            ]]);
        });
        $this->action('refund', ['refund_reason' => 'Request withdrawn'])->assertSessionHas('warning');
        $this->assertFalse($this->application->paymentCleared());
        $this->action('refund', ['refund_reason' => 'Request withdrawn'])->assertSessionHasErrors('payment');
        $this->action('check-refund')->assertSessionHas('success');
        $this->assertSame(PaymentStatus::Refunded, $this->payment->refresh()->status);
        $this->assertSame(1, $posts);
    }

    public function test_unpaid_issuance_is_blocked_before_pdf_generation(): void
    {
        $this->application->update(['status' => ServiceRequest::PROCESSING]);
        $this->expectException(PaymentRequired::class);
        app(DocumentIssuer::class)->issue($this->application);
    }

    public function test_cash_payment_clears_an_account_holder_for_issuance(): void
    {
        \Illuminate\Support\Facades\Storage::fake('supabase');
        $this->application->update([
            'user_id' => User::factory()->create(['role' => 'citizen'])->id,
            'status' => ServiceRequest::PROCESSING, 'submission_channel' => 'online',
        ]);
        $this->action('cash', ['amount_received' => '150'])->assertSessionHas('cash_receipt');
        $document = app(DocumentIssuer::class)->issue($this->application);
        $this->assertSame($this->application->id, $document->service_request_id);
        $this->assertSame(ServiceRequest::APPROVED, $this->application->refresh()->status);
    }

    public function test_legacy_application_needs_explicit_fee_assignment(): void
    {
        $legacy = ServiceRequest::factory()->create();
        $this->assertFalse($legacy->paymentCleared());
        $url = route('admin.payments.counter.assign', $legacy);
        $this->post($url, ['quoted' => '1', 'confirmed' => 1])->assertSessionHasErrors('payment');
        $this->assertNull($legacy->latestPayment);
        $this->post($url, ['quoted' => '120.35', 'confirmed' => 1])->assertSessionHas('success');
        $this->assertSame('120.35', $legacy->fresh()->latestPayment->amount);
    }
}
