<?php

namespace Tests\Feature;

use App\Models\CitizenProfile;
use App\Models\ContactMessage;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\SupabaseStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Covers staff ticket access, including signed participant photo URLs. */
class AdminTicketInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_conversation_renders_when_a_message_sender_was_deleted(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $sender = User::factory()->create(['role' => 'staff']);
        $serviceRequest = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-20261021-0001',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => $citizen->name,
            'address' => '1 Main Street',
            'age' => 30,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PENDING,
        ]);
        $ticket = $serviceRequest->ticket()->create([
            'user_id' => $citizen->id,
        ]);
        $ticket->messages()->create([
            'user_id' => $sender->id,
            'body' => 'Your request is being reviewed.',
        ]);

        $sender->delete();

        $response = $this->actingAs($admin)
            ->get(route('admin.tickets.show', $ticket));

        $response->assertOk()
            ->assertSee('Your request is being reviewed.')
            ->assertSee('Former account');
    }

    public function test_ticket_conversation_paginates_older_messages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $serviceRequest = ServiceRequest::factory()->create(['user_id' => $citizen->id]);
        $ticket = $serviceRequest->ticket()->create(['user_id' => $citizen->id]);

        foreach (range(1, 51) as $number) {
            $ticket->messages()->create([
                'user_id' => $citizen->id,
                'body' => sprintf('thread-message-%03d', $number),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('thread-message-051')
            ->assertDontSee('thread-message-001')
            ->assertSee('aria-label="Older messages"', false)
            ->assertSee('page=2')
            ->assertViewHas('messages', fn ($messages): bool => $messages->total() === 51
                && $messages->count() === 50
                && $messages->first()->body === 'thread-message-002'
                && $messages->last()->body === 'thread-message-051');

        $this->get(route('admin.tickets.show', ['ticket' => $ticket, 'page' => 2]))
            ->assertOk()
            ->assertSee('thread-message-001')
            ->assertSee('aria-label="Newer messages"', false)
            ->assertViewHas('messages', fn ($messages): bool => $messages->total() === 51
                && $messages->currentPage() === 2
                && $messages->count() === 1
                && $messages->first()->body === 'thread-message-001');
    }

    public function test_ticket_search_query_is_ignored_and_client_search_keeps_the_pager(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (range('A', 'K') as $index => $letter) {
            $serviceRequest = ServiceRequest::factory()->create([
                'applicant_name' => 'Ticket Citizen '.$letter,
            ]);
            $ticket = $serviceRequest->ticket()->create(['user_id' => $serviceRequest->user_id]);
            $ticket->messages()->create([
                'user_id' => $serviceRequest->user_id,
                'body' => 'Needle support message',
            ]);
            $ticket->forceFill(['updated_at' => now()->subMinutes($index)])->save();
        }

        $otherRequest = ServiceRequest::factory()->create(['applicant_name' => 'Unrelated Citizen']);
        $otherTicket = $otherRequest->ticket()->create(['user_id' => $otherRequest->user_id]);
        $otherTicket->messages()->create([
            'user_id' => $otherRequest->user_id,
            'body' => 'An unrelated support message',
        ]);
        $otherTicket->forceFill(['updated_at' => now()->addMinute()])->save();

        $response = $this->actingAs($admin)->get(route('admin.contact-messages.sections.table', [
            'search' => 'Needle',
            'per_page' => 10,
        ]));

        $response->assertOk()
            ->assertSee('Ticket Citizen A')
            ->assertSee('Unrelated Citizen')
            ->assertViewHas('tickets', fn ($tickets): bool => $tickets->total() === 12)
            ->assertSee('data-table-key="communications"', false)
            ->assertSee('placeholder="Search citizen, reference, or message"', false)
            ->assertSee('')
            ->assertSee('aria-label="Pagination"', false)
            ->assertDontSee('name="search"', false)
            ->assertDontSee('search=')
            ->assertSee('Next page', false);
    }

    public function test_inquiry_search_paginates_and_keeps_navigation_on_the_communications_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $inquiries = collect(range(1, 11))->map(fn (int $number): ContactMessage => ContactMessage::create([
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test',
            'service' => 'Barangay Clearance',
            'subject' => 'Needle inquiry '.$number,
            'body' => 'Please provide more information.',
            'status' => ContactMessage::NEW,
            'updated_at' => now()->addSeconds($number),
        ]));
        ContactMessage::create([
            'first_name' => 'Ana',
            'last_name' => 'Santos',
            'email' => 'ana@example.test',
            'service' => 'Other',
            'subject' => 'Unrelated inquiry',
            'body' => 'This message should not match.',
            'status' => ContactMessage::NEW,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.contact-messages.sections.table', [
            'communications_tab' => 'inquiries',
            'search' => 'Needle',
            'per_page' => 10,
        ]));

        $response->assertOk()
            ->assertSee('Needle inquiry 1')
            ->assertDontSee('Unrelated inquiry')
            ->assertSee(route('admin.contact-messages.index', [
                'communications_tab' => 'tickets',
                'per_page' => 10,
            ]))
            ->assertSee(route('admin.contact-messages.show', $inquiries->first()))
            ->assertViewHas('contactMessages', function ($paginator): bool {
                $nextPageUrl = $paginator->nextPageUrl();
                parse_str((string) parse_url($nextPageUrl, PHP_URL_QUERY), $query);

                return parse_url($nextPageUrl, PHP_URL_PATH) === parse_url(route('admin.contact-messages.index'), PHP_URL_PATH)
                    && $query['communications_page'] === '2'
                    && $query['communications_tab'] === 'inquiries'
                    && $query['search'] === 'Needle'
                    && $query['per_page'] === '10'
                    && $paginator->total() === 11;
            });

        $fallbackResponse = $this->actingAs($admin)->get(route('admin.contact-messages.sections.table', [
            'communications_tab' => 'inquiries',
            'search' => 'Needle',
            'per_page' => 10,
            'full' => 1,
        ]));

        $fallbackResponse->assertOk()
            ->assertViewHas('fullTable', true)
            ->assertSee('Communications Management')
            ->assertSee('Needle inquiry 1')
            ->assertViewHas('contactMessages', function ($paginator): bool {
                $nextPageUrl = $paginator->nextPageUrl();
                parse_str((string) parse_url($nextPageUrl, PHP_URL_QUERY), $query);

                return parse_url($nextPageUrl, PHP_URL_PATH) === parse_url(route('admin.contact-messages.sections.table'), PHP_URL_PATH)
                    && $query['full'] === '1'
                    && $query['communications_page'] === '2'
                    && $query['communications_tab'] === 'inquiries'
                    && $query['search'] === 'Needle'
                    && $query['per_page'] === '10';
            });
    }

    public function test_ticket_participant_photo_redirects_to_a_temporary_supabase_url(): void
    {
        $citizen = User::factory()->create([
            'role' => 'citizen',
        ]);
        CitizenProfile::create([
            'user_id' => $citizen->id,
            'phone' => '09171234567',
            'date_of_birth' => '1990-01-01',
            'address' => '1 Main Street, San Luis',
            'barangay' => 'San Luis',
            'photo_path' => 'profile-photos/citizen.png',
        ]);
        $serviceRequest = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-20261021-0002',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => $citizen->name,
            'address' => '1 Main Street',
            'age' => 30,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PENDING,
        ]);
        $ticket = $serviceRequest->ticket()->create([
            'user_id' => $citizen->id,
        ]);
        $this->mock(SupabaseStorage::class)
            ->shouldReceive('temporaryUrl')
            ->once()
            ->andReturn('https://storage.example/profile.jpg');

        $this->actingAs($citizen)
            ->get(route('tickets.participants.photo', [
                'ticket' => $ticket,
                'participant' => $citizen,
            ]))
            ->assertRedirect('https://storage.example/profile.jpg');
    }
}
