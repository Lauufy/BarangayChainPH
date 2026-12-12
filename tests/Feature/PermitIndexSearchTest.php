<?php

namespace Tests\Feature;

use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermitIndexSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_permit_search_filters_before_pagination_and_finds_custom_ids(): void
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
            ->assertDontSee('Unrelated Applicant')
            ->assertViewHas('requests', fn ($requests): bool => $requests->total() === 11)
            ->assertSee('data-table-key="permits"', false)
            ->assertSee('placeholder="Search applicant, reference, permit number, type, or status"', false)
            ->assertSee('aria-label="Pagination"', false)
            ->assertSee('name="search"', false)
            ->assertSee('search=Needle')
            ->assertSee('Next page', false);

        foreach (['BRGY-CUSTOM-REF-001', 'PERMIT-CUSTOM-ID-001'] as $id) {
            $this->get(route('admin.permits.sections.table', ['search' => $id]))
                ->assertOk()->assertSee('Needle Applicant A')
                ->assertViewHas('requests', fn ($requests): bool => $requests->total() === 1);
        }
    }

    public function test_permit_management_tabs_sort_search_status_and_pagination_work_together(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $original = IssuedDocument::factory()->for(ServiceRequest::factory()->state([
            'reference_number' => 'MATCH-ORIGINAL',
            'status' => ServiceRequest::APPROVED,
            'created_at' => now()->subMonth(),
        ]))->create();

        foreach (range(1, 11) as $index) {
            ServiceRequest::factory()->create([
                'reference_number' => sprintf('MATCH-REISSUE-%02d', $index),
                'request_type' => ServiceRequest::TYPE_REISSUE,
                'original_issued_document_id' => $original->id,
                'created_at' => now()->subDays(12 - $index),
                'status' => ServiceRequest::REJECTED,
            ]);
        }
        ServiceRequest::factory()->create([
            'reference_number' => 'MATCH-REISSUE-PENDING',
            'request_type' => ServiceRequest::TYPE_REISSUE,
            'original_issued_document_id' => $original->id,
        ]);
        ServiceRequest::factory()->create([
            'reference_number' => 'UNRELATED-REISSUE',
            'request_type' => ServiceRequest::TYPE_REISSUE,
            'original_issued_document_id' => $original->id,
            'status' => ServiceRequest::REJECTED,
        ]);

        $this->actingAs($admin)->get(route('admin.permits.sections.table', ['sort' => 'asc']))
            ->assertOk()->assertSeeTextInOrder(['All', 'Request', 'Reissue', 'MATCH-ORIGINAL', 'MATCH-REISSUE-01']);
        $this->get(route('admin.permits.index', ['full' => 1, 'permits_tab' => 'new']))
            ->assertOk()->assertSee('MATCH-ORIGINAL')->assertDontSee('MATCH-REISSUE-01')
            ->assertViewHas('tableData.requests', fn ($requests): bool => $requests->total() === 1);

        $query = ['permits_tab' => 'reissue', 'permits_status' => 'rejected', 'search' => 'match-reissue'];
        $this->get(route('admin.permits.sections.table', $query))->assertOk()
            ->assertSeeTextInOrder(['MATCH-REISSUE-11', 'MATCH-REISSUE-10'])
            ->assertDontSee('MATCH-REISSUE-PENDING')->assertDontSee('MATCH-ORIGINAL')->assertDontSee('UNRELATED-REISSUE');
        $this->get(route('admin.permits.sections.table', $query + ['sort' => 'asc']))->assertOk()
            ->assertSeeTextInOrder(['MATCH-REISSUE-01', 'MATCH-REISSUE-02', 'MATCH-REISSUE-10'])
            ->assertSee(route('admin.permits.index', ['permits_tab' => 'reissue', 'permits_status' => 'rejected',
                'search' => 'match-reissue', 'sort' => 'asc', 'per_page' => 10, 'page' => 2]))
            ->assertSee(route('admin.permits.index', ['permits_status' => 'pending', 'permits_tab' => 'reissue',
                'search' => 'match-reissue', 'sort' => 'asc', 'per_page' => 10]))
            ->assertDontSee('MATCH-REISSUE-11');
        $this->get(route('admin.permits.sections.table', $query + ['sort' => 'asc', 'page' => 2]))->assertOk()
            ->assertSee('MATCH-REISSUE-11')->assertDontSee('MATCH-REISSUE-10');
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
