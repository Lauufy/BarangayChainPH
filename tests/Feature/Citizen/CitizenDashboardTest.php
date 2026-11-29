<?php

namespace Tests\Feature\Citizen;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CitizenDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_only_the_citizens_own_request_statuses(): void
    {
        $citizen = User::factory()->create(['role' => 'citizen']);
        $otherCitizen = User::factory()->create(['role' => 'citizen']);

        ServiceRequest::factory()->create([
            'user_id' => $citizen->id,
            'reference_number' => 'OWN-REQUEST-1001',
            'status' => ServiceRequest::PROCESSING,
        ]);
        ServiceRequest::factory()->create([
            'user_id' => $otherCitizen->id,
            'reference_number' => 'OTHER-REQUEST-2002',
            'status' => ServiceRequest::APPROVED,
        ]);

        ServiceRequest::factory()->create([
            'user_id' => $citizen->id,
            'status' => ServiceRequest::RESUBMISSION_REQUIRED,
        ]);

        $this->actingAs($citizen)
            ->get(route('citizen.dashboard.sections.recent'))
            ->assertOk()
            ->assertSee('Corrections required')
            ->assertSee('OWN-REQUEST-1001')
            ->assertSee('Processing')
            ->assertDontSee('OTHER-REQUEST-2002');
    }

    public function test_dashboard_shows_an_empty_state_when_the_citizen_has_no_requests(): void
    {
        $citizen = User::factory()->create(['role' => 'citizen']);

        $this->actingAs($citizen)
            ->get(route('citizen.dashboard.sections.recent'))
            ->assertOk()
            ->assertSee('No applications yet')
            ->assertSee('Request a document to get started');
    }

    public function test_dashboard_full_page_fallback_renders_only_the_citizens_recent_requests(): void
    {
        $citizen = User::factory()->create(['role' => 'citizen']);
        $otherCitizen = User::factory()->create(['role' => 'citizen']);
        ServiceRequest::factory()->for($citizen)->create([
            'reference_number' => 'OWN-FALLBACK-0001',
        ]);
        ServiceRequest::factory()->for($otherCitizen)->create([
            'reference_number' => 'OTHER-FALLBACK-0002',
        ]);

        $this->actingAs($citizen)
            ->get(route('citizen.dashboard', ['full' => 1]))
            ->assertOk()
            ->assertSee('OWN-FALLBACK-0001')
            ->assertDontSee('OTHER-FALLBACK-0002')
            ->assertDontSee('data-lazy-section', false);
    }
}
