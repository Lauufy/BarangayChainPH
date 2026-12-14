<?php

namespace Tests\Feature\Reports;

use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentReportTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = ['from' => '2026-12-14', 'to' => '2026-12-14'];

    private function payment(array $values = [], ?ServiceRequest $application = null): Payment
    {
        $application ??= ServiceRequest::factory()->create(['applicant_name' => 'Sample Resident']);

        return $application->payments()->forceCreate($values + [
            'reference_number' => 'PAY-'.Str::ulid(),
            'amount' => '100.25', 'status' => 'unpaid',
            'created_at' => CarbonImmutable::parse('2026-12-13T16:00:00Z'),
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_staff_access_is_limited_and_payment_detail_uses_existing_receipt(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['payments.view', 'reports.view']]);
        $payment = $this->payment(['status' => 'paid', 'method' => 'cash', 'paid_at' => now(),
            'received_by' => $staff->id, 'amount_received' => '120', 'change' => '19.75']);
        $url = route('admin.payments.index', ['detail' => $payment->id]);
        $this->actingAs($staff)->get($url)->assertOk()->assertSee('Payment details')->assertSee('₱19.75')
            ->assertSee(route('payments.receipt', $payment))->assertSee('Sample Resident');
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.details_viewed', 'user_id' => $staff->id]);
        $this->getJson(route('admin.reports.tabs', ['tab' => 'payments']))->assertForbidden();
        $this->getJson(route('admin.exports.show', ['module' => 'reports', 'format' => 'csv']))->assertForbidden();
        foreach (['citizen', 'staff'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'permissions' => []]))->getJson($url)->assertForbidden();
        }
    }

    public function test_combined_filters_and_mixed_offset_creation_times(): void
    {
        $this->actingAs($this->admin());
        $values = ['method' => 'GCash', 'status' => 'paid', 'paid_at' => now(), 'xendit_payment_id' => 'py-first'];
        $first = $this->payment($values);
        $last = $this->payment(['created_at' => CarbonImmutable::parse('2026-12-14T23:59:59+08:00'), 'xendit_payment_id' => 'py-last'] + $values);
        $next = $this->payment(['created_at' => CarbonImmutable::parse('2026-12-14T16:00:00Z'), 'xendit_payment_id' => 'py-next'] + $values);
        $unpaid = $this->payment();
        $params = self::PERIOD + ['search' => 'sample resident', 'method' => 'GCash', 'status' => 'paid'];
        $this->get(route('admin.payments.index', $params))->assertOk()->assertSeeInOrder([$last->reference_number, $first->reference_number])
            ->assertDontSee($next->reference_number)->assertDontSee($unpaid->reference_number);
        $this->get(route('admin.payments.index', $params + ['sort' => 'oldest']))->assertOk()
            ->assertSeeInOrder([$first->reference_number, $last->reference_number]);
        foreach ([$first->reference_number, $first->serviceRequest->reference_number] as $reference) {
            $this->get(route('admin.payments.index', ['search' => $reference]))->assertOk()
                ->assertSee($first->reference_number)->assertDontSee($last->reference_number);
        }
        $this->getJson(route('admin.payments.index', ['status' => 'bogus', 'method' => 'bogus', 'sort' => 'bad',
            'from' => '2026-12-14', 'to' => '2026-12-13']))->assertUnprocessable()->assertJsonValidationErrors(['status', 'method', 'sort', 'to']);
    }

    public function test_report_uses_independent_event_dates_latest_open_balance_and_separate_test_totals(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $start = CarbonImmutable::parse('2026-12-13T16:00:00Z');
        $cash = ['method' => 'cash', 'received_by' => $admin->id, 'amount_received' => '100.25', 'change' => '0.00'];
        $this->payment(['status' => 'refunded', 'paid_at' => $start, 'refunded_at' => $start->addDay()] + $cash);
        $this->payment(['amount' => '25.15', 'amount_received' => '25.15', 'status' => 'refunded',
            'paid_at' => $start->subSecond(), 'refunded_at' => $start] + $cash);
        $this->payment(['method' => 'GCash', 'xendit_payment_id' => 'py-example', 'status' => 'paid',
            'amount' => '200.00', 'paid_at' => $start->addDay()->subSecond()]);
        $this->payment(['status' => 'waived', 'waiver_reason' => 'Approved exemption', 'waived_by' => $admin->id,
            'amount' => '9.99', 'waived_at' => $start]);
        $expired = $this->payment(['status' => 'expired']);
        $this->payment(['status' => 'pending'], $expired->serviceRequest);
        $this->payment([], ServiceRequest::factory()->create(['status' => 'cancelled']));
        $this->payment([], ServiceRequest::factory()->create(['service_type' => ServiceRequest::CERTIFICATE_OF_INDIGENCY]));
        $params = self::PERIOD + ['permit_type' => ServiceRequest::BARANGAY_CLEARANCE];
        $this->get(route('admin.reports.tabs', ['tab' => 'payments'] + $params))->assertOk()
            ->assertSeeInOrder(['Cash collected', '₱100.25', 'Cash refunded', '₱25.15', 'Net cash', '₱75.10',
                'Xendit collected (TEST)', '₱200.00', 'Fees waived', '₱9.99', 'Outstanding now (all dates)', '₱100.25'])
            ->assertSee('GCash (TEST)')->assertDontSee('Sample Resident');
        $this->get(route('admin.reports.index', ['full' => 1, 'tab' => 'payments'] + $params))
            ->assertOk()->assertSee('₱75.10');
        $csv = $this->get(route('admin.exports.show', ['module' => 'reports', 'format' => 'csv',
            'scope' => 'custom', 'datasets' => ['payment-totals', 'payment-breakdown']] + $params))->assertOk()->streamedContent();
        $this->assertStringContainsString('75.10', $csv);
        $this->assertStringContainsString('GCash (TEST)', $csv);
        $this->assertStringNotContainsString('Sample Resident', $csv);
        foreach (['pdf' => '%PDF-', 'xlsx' => 'PK'] as $format => $signature) {
            $export = $this->get(route('admin.exports.show', ['module' => 'reports', 'format' => $format,
                'scope' => 'custom', 'datasets' => ['payment-totals', 'payment-breakdown']] + $params))->assertOk();
            $this->assertStringStartsWith($signature, $format === 'pdf' ? $export->getContent() : $export->streamedContent());
        }
    }

    public function test_outstanding_excludes_superseded_attempts_and_refunds_can_exceed_cash_collected(): void
    {
        $admin = $this->admin();
        $old = $this->payment(['status' => 'failed']);
        $this->payment(['status' => 'refunded', 'paid_at' => CarbonImmutable::parse('2026-12-13T15:59:59Z'),
            'refunded_at' => CarbonImmutable::parse('2026-12-13T16:00:00Z'), 'method' => 'cash',
            'received_by' => $admin->id, 'amount_received' => '100.25', 'change' => '0.00'], $old->serviceRequest);
        $this->actingAs($admin)->get(route('admin.reports.tabs', ['tab' => 'payments'] + self::PERIOD))
            ->assertOk()->assertSeeInOrder(['Net cash', '₱-100.25', 'Outstanding now (all dates)', '₱0.00']);
    }
}
