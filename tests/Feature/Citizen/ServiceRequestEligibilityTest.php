<?php

namespace Tests\Feature\Citizen;

use App\Models\IdentityVerification;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ServiceRequestEligibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_zero_fee_is_disclosed_and_waived_without_creating_a_receipt(): void
    {
        $citizen = $this->verifiedCitizen();
        \App\Models\ServiceFee::create([
            'service_type' => ServiceRequest::CERTIFICATE_OF_INDIGENCY,
            'amount' => '0', 'updated_by' => User::factory()->create(['role' => 'admin'])->id,
        ]);
        $this->actingAs($citizen)->get(route('citizen.certificate-of-indigency'))->assertOk()->assertSee('Free service');
        $this->post(route('citizen.certificate-of-indigency.store'), $this->submission())->assertRedirect(route('citizen.applications'));
        $application = ServiceRequest::sole();
        $this->assertTrue($application->paymentCleared());
        $this->get(route('citizen.applications.show', $application))->assertOk()->assertSee('Waived')
            ->assertDontSee('Pay ₱')->assertDontSee('Download Receipt');
        $this->getJson(route('payments.receipt', $application->latestPayment))->assertNotFound();
    }

    public function test_online_submission_uses_configured_fee_and_ignores_tampered_amount(): void
    {
        $citizen = $this->verifiedCitizen();
        \App\Models\ServiceFee::create([
            'service_type' => ServiceRequest::CERTIFICATE_OF_INDIGENCY,
            'amount' => '42.50', 'updated_by' => User::factory()->create(['role' => 'admin'])->id,
        ]);
        $this->actingAs($citizen)->post(route('citizen.certificate-of-indigency.store'),
            $this->submission() + ['amount' => 0, 'status' => 'paid'])->assertRedirect(route('citizen.applications'));
        $application = ServiceRequest::sole();
        $this->assertSame('42.50', $application->latestPayment->amount);
        $this->get(route('citizen.applications.show', $application))->assertOk()->assertSee('Pay ₱42.50');
        $this->get(route('citizen.payments.index'))->assertOk()->assertSee($application->latestPayment->reference_number);
    }

    public function test_an_active_document_blocks_only_the_same_service_and_owner(): void
    {
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 12)->setTime(12, 0));
        $citizen = $this->verifiedCitizen();
        $request = $this->previousRequest($citizen, ServiceRequest::APPROVED);
        IssuedDocument::factory()->for($request)->create(['expires_at' => now()->addDay()->endOfDay()]);
        $message = 'You already have an active Certificate of Indigency. You can request again after it expires on December 13, 2026.';

        $this->actingAs($citizen)->get(route('citizen.services'))
            ->assertOk()
            ->assertSeeText($message)
            ->assertSee('disabled aria-describedby="service-blocker-certificate-of-indigency"', false)
            ->assertSee('href="'.route('citizen.applications.show', $request).'"', false)
            ->assertDontSee('href="'.route('citizen.certificate-of-indigency').'"', false)
            ->assertSee('href="'.route('citizen.barangay-clearance').'"', false);

        $this->get(route('citizen.certificate-of-indigency'))
            ->assertRedirect(route('citizen.services'))
            ->assertSessionHas('error', $message);

        $this->postJson(route('citizen.certificate-of-indigency.store'))
            ->assertConflict()
            ->assertJsonPath('message', $message);

        $otherCitizen = $this->verifiedCitizen();
        $this->actingAs($otherCitizen)->post(route('citizen.certificate-of-indigency.store'), $this->submission())
            ->assertRedirect(route('citizen.applications'))
            ->assertSessionHas('success');
        $this->assertDatabaseCount('service_requests', 2);
    }

    #[DataProvider('inProgressStatuses')]
    public function test_an_in_progress_request_blocks_the_card_and_direct_post(string $status, string $label): void
    {
        $citizen = $this->verifiedCitizen();
        $request = $this->previousRequest($citizen, $status);
        $message = "Your Certificate of Indigency request is still being processed (Status: {$label}). You can't submit another one yet.";

        $this->actingAs($citizen)->get(route('citizen.services'))
            ->assertOk()
            ->assertSeeText($message)
            ->assertSee('href="'.route('citizen.applications.show', $request).'"', false)
            ->assertDontSee('href="'.route('citizen.certificate-of-indigency').'"', false);

        $this->post(route('citizen.certificate-of-indigency.store'), $this->submission())
            ->assertRedirect(route('citizen.services'))
            ->assertSessionHas('error', $message);
        $this->assertDatabaseCount('service_requests', 1);
        $this->assertDatabaseCount('tickets', 0);
    }

    public static function inProgressStatuses(): array
    {
        return [
            'pending' => [ServiceRequest::PENDING, 'Pending'],
            'under review' => [ServiceRequest::PROCESSING, 'Under review'],
            'resubmission required' => [ServiceRequest::RESUBMISSION_REQUIRED, 'Resubmission required'],
            'approved before issuance' => [ServiceRequest::APPROVED, 'Approved'],
        ];
    }

    #[DataProvider('availableHistory')]
    public function test_a_resolved_request_allows_the_citizen_to_request_again(string $status, ?string $documentState): void
    {
        $citizen = $this->verifiedCitizen();
        $request = $this->previousRequest($citizen, $status);

        if ($documentState !== null) {
            IssuedDocument::factory()->for($request)->create([
                'issued_at' => now()->subMonth(),
                'expires_at' => $documentState === 'expired' ? now()->subDay() : now()->addDay(),
                'revoked_at' => $documentState === 'revoked' ? now() : null,
            ]);
        }

        $this->actingAs($citizen)->get(route('citizen.services'))
            ->assertOk()
            ->assertSee('href="'.route('citizen.certificate-of-indigency').'"', false)
            ->assertDontSee('service-blocker-certificate-of-indigency');
        $this->get(route('citizen.certificate-of-indigency'))->assertOk();
        $this->post(route('citizen.certificate-of-indigency.store'), $this->submission())
            ->assertRedirect(route('citizen.applications'))
            ->assertSessionHas('success');
        $this->assertDatabaseCount('service_requests', 2);
        $this->assertDatabaseHas('service_requests', [
            'user_id' => $citizen->id,
            'service_type' => ServiceRequest::CERTIFICATE_OF_INDIGENCY,
            'status' => ServiceRequest::PENDING,
        ]);
    }

    public static function availableHistory(): array
    {
        return [
            'expired' => [ServiceRequest::APPROVED, 'expired'],
            'revoked' => [ServiceRequest::APPROVED, 'revoked'],
            'rejected' => [ServiceRequest::REJECTED, null],
            'cancelled' => [ServiceRequest::CANCELLED, null],
        ];
    }

    public function test_a_legacy_document_without_an_expiry_remains_active(): void
    {
        $citizen = $this->verifiedCitizen();
        $request = $this->previousRequest($citizen, ServiceRequest::APPROVED);
        IssuedDocument::factory()->for($request)->create(['expires_at' => null]);

        $this->actingAs($citizen)->get(route('citizen.services'))->assertOk()
            ->assertSeeText('You already have an active Certificate of Indigency. No expiry date is recorded.')
            ->assertDontSee('href="'.route('citizen.certificate-of-indigency').'"', false);
    }

    public function test_the_services_page_loads_requests_and_documents_in_bulk(): void
    {
        $citizen = $this->verifiedCitizen();
        foreach ([ServiceRequest::BARANGAY_CLEARANCE, ServiceRequest::CERTIFICATE_OF_INDIGENCY] as $type) {
            $request = ServiceRequest::factory()->for($citizen)->create([
                'status' => ServiceRequest::APPROVED,
                'service_type' => $type,
            ]);
            IssuedDocument::factory()->for($request)->create(['expires_at' => now()->addDay()]);
        }

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->actingAs($citizen)->get(route('citizen.services'))->assertOk()
            ->assertSeeText('You already have an active Barangay Clearance.')
            ->assertSeeText('You already have an active Certificate of Indigency.');

        $this->assertCount(1, preg_grep('/from "service_requests"/', $queries));
        $this->assertCount(1, preg_grep('/from "issued_documents"/', $queries));
    }

    public function test_the_submission_rechecks_eligibility_inside_the_transaction(): void
    {
        $citizen = $this->verifiedCitizen();
        $initialTransactionLevel = DB::transactionLevel();
        $eligibilityChecks = [];

        DB::listen(function (QueryExecuted $query) use ($citizen, &$eligibilityChecks): void {
            if (! str_starts_with($query->sql, 'select') || ! str_contains($query->sql, 'from "service_requests"')) {
                return;
            }

            $eligibilityChecks[] = $query->connection->transactionLevel();
            if (count($eligibilityChecks) === 1) {
                // Simulate a request committed after the first eligibility read.
                $this->previousRequest($citizen, ServiceRequest::PENDING);
            }
        });

        $this->actingAs($citizen)->post(route('citizen.certificate-of-indigency.store'), $this->submission())
            ->assertRedirect(route('citizen.services'))
            ->assertSessionHas('error', "Your Certificate of Indigency request is still being processed (Status: Pending). You can't submit another one yet.");

        $this->assertSame([$initialTransactionLevel, $initialTransactionLevel + 1], $eligibilityChecks);
        $this->assertDatabaseCount('service_requests', 1);
        $this->assertDatabaseCount('tickets', 0);
    }

    private function verifiedCitizen(): User
    {
        $citizen = User::factory()->create(['role' => 'citizen']);
        $citizen->citizenProfile()->create([
            'date_of_birth' => '1990-01-01',
            'address' => '1 Main Street, San Luis',
            'barangay' => 'San Luis',
            'civil_status' => 'Single',
            'nationality' => 'Filipino',
            'gender' => 'Female',
            'place_of_birth' => 'San Luis',
            'city_municipality' => 'San Luis',
            'province' => 'Rizal',
            'zip_code' => '1234',
        ]);
        IdentityVerification::factory()->for($citizen)->create(['status' => IdentityVerification::VERIFIED]);

        return $citizen;
    }

    private function previousRequest(User $citizen, string $status): ServiceRequest
    {
        return ServiceRequest::factory()->for($citizen)->create([
            'service_type' => ServiceRequest::CERTIFICATE_OF_INDIGENCY,
            'status' => $status,
        ]);
    }

    private function submission(): array
    {
        return ['purpose' => 'Others', 'purpose_other' => 'School supplies', 'agree_truth' => '1'];
    }
}
