<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermitIndexSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_permit_search_is_local_and_custom_ids_are_searchable_without_a_database_filter(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (range('A', 'K') as $index => $letter) {
            ServiceRequest::factory()->create([
                'applicant_name' => 'Needle Applicant '.$letter,
                ...($index === 0 ? [
                    'reference_number' => 'BRGY-CUSTOM-REF-001',
                    'permit_number' => 'PERMIT-CUSTOM-ID-001',
                ] : []),
                'created_at' => now()->subMinutes($index),
                'updated_at' => now()->subMinutes($index),
            ]);
        }

        ServiceRequest::factory()->create(['applicant_name' => 'Unrelated Applicant']);

        $shell = $this->actingAs($admin)->get(route('admin.permits.index', [
            'search' => 'Needle',
            'per_page' => 10,
        ]));

        $shell->assertOk()
            ->assertSee('data-lazy-section', false)
            ->assertSee('/admin/permits/sections/table', false);

        $response = $this->actingAs($admin)->get(route('admin.permits.sections.table', [
            'search' => 'Needle',
            'per_page' => 10,
        ]));

        $response->assertOk()
            ->assertSee('Needle Applicant A')
            ->assertSee('BRGY-CUSTOM-REF-001')
            ->assertSee('PERMIT-CUSTOM-ID-001')
            ->assertSee('Unrelated Applicant')
            ->assertViewHas('requests', fn ($requests): bool => $requests->total() === 12)
            ->assertSee('data-table-key="permits"', false)
            ->assertSee('placeholder="Search applicant, reference, permit number, type, or status"', false)
            ->assertSee('aria-label="Pagination"', false)
            ->assertDontSee('name="search"', false)
            ->assertDontSee('search=')
            ->assertSee('Next page', false);
    }

    public function test_permit_full_page_fallback_renders_sections_and_preserves_pagination(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        ServiceRequest::factory()->count(11)->create();

        $this->actingAs($admin)
            ->get(route('admin.permits.index', ['full' => 1, 'per_page' => 10]))
            ->assertOk()
            ->assertSee('Total Requests')
            ->assertSee('Applicant')
            ->assertSee('full=1')
            ->assertSee('page=2')
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('admin.permits.index', ['full' => 1, 'per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertDontSee('data-lazy-section', false);
    }
}
