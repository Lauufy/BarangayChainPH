<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\ServiceFee;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_configuration_only_exposes_development_keys(): void
    {
        $original = $_ENV['XENDIT_SECRET_KEY'] ?? null;
        $server = $_SERVER['XENDIT_SECRET_KEY'] ?? null;
        try {
            foreach (['', 'xnd_production_example', 'xnd_development_', 'xnd_development_example'] as $key) {
                $_SERVER['XENDIT_SECRET_KEY'] = $_ENV['XENDIT_SECRET_KEY'] = $key;
                $services = require config_path('services.php');
                $this->assertSame($key === 'xnd_development_example' ? $key : null, $services['xendit']['secret_key']);
            }
        } finally {
            unset($_ENV['XENDIT_SECRET_KEY'], $_SERVER['XENDIT_SECRET_KEY']);
            if ($original !== null) {
                $_ENV['XENDIT_SECRET_KEY'] = $original;
            }
            if ($server !== null) {
                $_SERVER['XENDIT_SECRET_KEY'] = $server;
            }
        }
    }

    private function fee(string $amount): ServiceFee
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        return ServiceFee::create(['service_type' => ServiceRequest::BARANGAY_CLEARANCE, 'amount' => $amount, 'updated_by' => $admin->id]);
    }

    public function test_missing_fee_is_not_free(): void
    {
        $request = ServiceRequest::factory()->create();
        $this->assertFalse($request->paymentCleared());
        $this->expectException(ValidationException::class);
        app(PaymentService::class)->initialize($request);
    }

    public function test_snapshot_survives_fee_changes_and_duplicate_initialization(): void
    {
        $fee = $this->fee('150.25');
        $request = ServiceRequest::factory()->create();
        $service = app(PaymentService::class);
        $first = $service->initialize($request);
        $fee->update(['amount' => '0']);
        $second = $service->initialize($request);
        $this->assertTrue($first->is($second));
        $this->assertSame('150.25', $second->amount);
        $this->assertSame(PaymentStatus::Unpaid, $second->status);
        $this->assertFalse($request->paymentCleared());
        $this->assertSame(1, $request->payments()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.initialized', 'subject_id' => $first->id]);
    }

    public function test_free_service_is_automatically_waived(): void
    {
        $this->fee('0');
        $request = ServiceRequest::factory()->create();
        $payment = app(PaymentService::class)->initialize($request);
        $this->assertSame(PaymentStatus::Waived, $payment->status);
        $this->assertSame('Free service', $payment->waiver_reason);
        $this->assertNotNull($payment->waived_at);
        $this->assertNull($payment->paid_at);
        $this->assertTrue($request->paymentCleared());
    }

    public function test_only_paid_and_waived_clear_the_payment_requirement(): void
    {
        foreach (PaymentStatus::cases() as $status) {
            $this->assertSame(in_array($status->value, ['paid', 'waived'], true), $status->permitsIssuance());
        }
    }

    public function test_database_blocks_a_second_active_payment(): void
    {
        $this->fee('25');
        $payment = app(PaymentService::class)->initialize(ServiceRequest::factory()->create());
        $duplicate = $payment->replicate();
        $duplicate->reference_number = 'OTHER';
        $this->expectException(UniqueConstraintViolationException::class);
        $duplicate->save();
    }

    public function test_duplicate_webhook_event_key_is_blocked(): void
    {
        $event = ['event_key' => 'test-event', 'event_type' => 'test'];
        DB::table('payment_webhook_events')->insert($event);
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('payment_webhook_events')->insert($event);
    }
}
