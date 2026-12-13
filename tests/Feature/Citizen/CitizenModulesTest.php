<?php

namespace Tests\Feature\Citizen;

use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CitizenModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_shows_confirmation_only_for_the_current_confirmed_document(): void
    {
        $citizen = User::factory()->create(['role' => 'citizen']);
        $application = ServiceRequest::factory()->for($citizen)->create(['status' => ServiceRequest::PENDING]);
        $application->ticket()->create(['user_id' => $citizen->id, 'status' => Ticket::OPEN]);
        $document = IssuedDocument::factory()->for($application)->create();
        $record = $document->blockchainRecord()->create(['tx_hash' => '0x'.str_repeat('a', 64)]);
        $url = route('citizen.applications.show', $application);
        $form = route('citizen.help.create', ['application' => $application->reference_number]);

        $this->actingAs($citizen)->get($url)->assertOk()->assertSeeText('View Ticket')->assertDontSee($form);

        $application->update(['status' => ServiceRequest::APPROVED]);
        $this->get($url)->assertOk()
            ->assertSeeText('being prepared')->assertDontSeeText('Blockchain confirmed')
            ->assertDontSeeText('View on Documents Page')->assertSeeText('View Ticket')->assertDontSee($form);

        $record->update(['recorded_at' => now()]);
        $this->get($url)->assertOk()->assertSeeText('Blockchain confirmed')
            ->assertSeeText('View on Documents Page')->assertSee('href="'.route('citizen.documents').'"', false)
            ->assertDontSeeText('being prepared')->assertSeeText('View Ticket')->assertDontSee($form);

        $application->ticket->update(['status' => Ticket::CLOSED]);
        IssuedDocument::factory()->for($application)->create(['version' => 2]);
        $this->get($url)->assertOk()->assertSeeText('being prepared')->assertDontSeeText('View on Documents Page')
            ->assertSeeText('Request Help')->assertSee($form)->assertDontSeeText('View Ticket');
    }

    public function test_citizen_can_render_each_portal_module(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => 'citizen',
        ]));

        foreach ($this->citizenModulePages() as $routeName => $viewName) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertViewIs($viewName);
        }
    }

    public function test_guest_is_redirected_to_login_from_each_portal_module(): void
    {
        foreach (array_keys($this->citizenModulePages()) as $routeName) {
            $this->get(route($routeName))
                ->assertRedirect(route('login'));
        }
    }

    public function test_non_citizen_is_forbidden_from_each_portal_module(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => 'staff',
        ]));

        foreach (array_keys($this->citizenModulePages()) as $routeName) {
            $this->get(route($routeName))
                ->assertRedirect()
                ->assertSessionHas('error_warning.title', 'Access denied');
        }
    }

    public function test_applications_full_page_fallback_keeps_pagination_and_request_ownership(): void
    {
        $citizen = User::factory()->create(['role' => 'citizen']);
        $otherCitizen = User::factory()->create(['role' => 'citizen']);
        foreach (range(1, 11) as $number) {
            ServiceRequest::factory()->for($citizen)->create([
                'reference_number' => 'OWN-APPLICATION-'.$number,
            ]);
        }
        ServiceRequest::factory()->for($otherCitizen)->create([
            'reference_number' => 'OTHER-APPLICATION-1',
        ]);

        $this->actingAs($citizen)
            ->get(route('citizen.applications', ['full' => 1]))
            ->assertOk()
            ->assertSee('OWN-APPLICATION-')
            ->assertDontSee('OTHER-APPLICATION-1')
            ->assertSee('full=1')
            ->assertSee('page=2')
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('citizen.applications', ['full' => 1, 'page' => 2]))
            ->assertOk()
            ->assertDontSee('data-lazy-section', false);
    }

    public function test_documents_full_page_fallback_keeps_pagination_and_request_ownership(): void
    {
        $citizen = User::factory()->create(['role' => 'citizen']);
        $otherCitizen = User::factory()->create(['role' => 'citizen']);
        foreach (range(1, 11) as $number) {
            ServiceRequest::factory()->for($citizen)->create([
                'status' => ServiceRequest::APPROVED,
                'reference_number' => 'OWN-DOCUMENT-'.$number,
            ]);
        }
        ServiceRequest::factory()->for($otherCitizen)->create([
            'status' => ServiceRequest::APPROVED,
            'reference_number' => 'OTHER-DOCUMENT-1',
        ]);

        $this->actingAs($citizen)
            ->get(route('citizen.documents', ['full' => 1]))
            ->assertOk()
            ->assertSee('OWN-DOCUMENT-')
            ->assertDontSee('OTHER-DOCUMENT-1')
            ->assertSee('full=1')
            ->assertSee('page=2')
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('citizen.documents', ['full' => 1, 'page' => 2]))
            ->assertOk()
            ->assertDontSee('data-lazy-section', false);
    }

    /**
     * @return array<string, string>
     */
    private function citizenModulePages(): array
    {
        return [
            'citizen.dashboard' => 'citizen.dashboard.index',
            'citizen.services' => 'citizen.services.index',
            'citizen.documents' => 'citizen.documents.index',
            'citizen.applications' => 'citizen.applications.index',
            'citizen.profile' => 'citizen.profile.show',
            'citizen.identity-verification' => 'citizen.identity-verifications.index',
        ];
    }
}
