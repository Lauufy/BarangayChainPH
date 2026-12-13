<?php

namespace Tests\Feature;

use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HelpTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_citizen_can_browse_and_search_help_articles(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'citizen']));

        $article = route('citizen.help.article', 'how-to-track-your-permit-request');

        // Index: articles are shown inline as accordions
        $this->get(route('citizen.help.index'))->assertOk()
            ->assertSee('Need more help?')
            ->assertSee('How to track your permit request')
            ->assertSee('How to request a Cedula or Community Tax Certificate')
            ->assertSee('href="/citizen/cedula"', false)
            ->assertSee('href="/citizen/identity-verification"', false)
            ->assertSee('data-category="Certificates"', false)
            ->assertSee('data-category="Verification &amp; QR"', false)
            ->assertSee('data-category="Account &amp; Identity"', false)
            ->assertDontSee($article);

        // Category pages
        foreach (['permits-clearances' => 13, 'certificates' => 9, 'verification-qr' => 6, 'account-identity' => 10] as $slug => $count) {
            $this->get(route('citizen.help.category', $slug))->assertOk()
                ->assertViewIs('citizen.help.category')
                ->assertViewHas('articles', fn ($articles) => $articles->count() === $count
                    && $articles->every(fn ($guide) => $guide->category->slug === $slug));
        }

        // Search
        $this->get(route('citizen.help.index', ['q' => 'TRACK YOUR PERMIT']))->assertOk()
            ->assertSee('How to track your permit request')
            ->assertSee('Pending')
            ->assertDontSee($article)
            ->assertSee('value="TRACK YOUR PERMIT"', false);

        $this->get($article)->assertOk()->assertSee('How to track your permit request');
    }

    public function test_file_only_help_ticket_is_private_and_receives_replies(): void
    {
        Storage::fake('supabase');
        $owner = User::factory()->create(['role' => 'citizen']);
        $other = User::factory()->create(['role' => 'citizen']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($owner)->post(route('citizen.help.store'), [
            'attachment' => UploadedFile::fake()->createWithContent('details.txt', 'Test document'),
        ])->assertSessionHasNoErrors();

        $ticket = Ticket::sole();
        $this->assertSame(route('admin.tickets.show', $ticket), $admin->unreadNotifications()->sole()->data['url']);
        $message = $ticket->messages()->where('is_system', false)->sole();
        $this->assertNull($ticket->service_request_id);
        Storage::disk('supabase')->assertExists($message->attachment_path);
        $this->get(route('citizen.help.tickets'))->assertOk()->assertSee($ticket->reference());
        $this->get($ticket->citizenUrl())->assertOk()->assertSee('Download details.txt');
        $attachment = route('tickets.attachment', $message);
        $this->get($attachment)->assertDownload('details.txt');

        $this->actingAs($other)->get($attachment)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->get($ticket->citizenUrl())
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->post(route('citizen.help.reply', $ticket), ['body' => 'Hello'])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');

        $this->actingAs($admin)->get(route('admin.contact-messages.index'))->assertOk()->assertSee($ticket->reference());
        $this->get(route('admin.tickets.show', $ticket))->assertOk()->assertSee('Download details.txt');
        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'Received'])->assertRedirect();
        $this->assertSame($ticket->citizenUrl(), $owner->notifications()->firstOrFail()->data['url']);
        $this->actingAs($owner)->get($ticket->citizenUrl())->assertOk()->assertSee('Received');
    }

    public function test_closed_application_ticket_help_preserves_the_request_id_in_admin_communications(): void
    {
        $citizen = User::factory()->create(['role' => 'citizen']);
        $admin = User::factory()->create(['role' => 'admin']);
        $application = ServiceRequest::factory()->for($citizen)->create(['status' => ServiceRequest::APPROVED]);
        $applicationTicket = $application->ticket()->create(['user_id' => $citizen->id, 'status' => Ticket::CLOSED]);
        $form = route('citizen.help.create', ['application' => $application->reference_number]);

        $this->actingAs($citizen)->get(route('citizen.applications.show', $application))->assertOk()
            ->assertSeeText('This application ticket is closed.')
            ->assertSeeText('Request Help')
            ->assertSee('href="'.$form.'"', false)
            ->assertSeeText('Ticket history')
            ->assertDontSeeText('View Ticket');

        $page = $this->get($form)->assertOk()
            ->assertSeeText('Request ID')
            ->assertSee('value="'.$application->reference_number.'"', false);

        $payload = [
            'application' => $application->reference_number,
            'submission_token' => $page->viewData('submissionToken'),
            'request_id' => 'INJECTED-REFERENCE',
            'service' => 'Download or print',
            'body' => 'Can I request a printed copy?',
        ];
        $this->from($form)->post(route('citizen.help.store'), array_replace($payload, ['service' => '']))
            ->assertRedirect($form)->assertSessionHasErrors('service');
        $retryPage = $this->get($form)->assertOk()
            ->assertSee('value="'.$application->reference_number.'"', false)
            ->assertDontSee('INJECTED-REFERENCE')
            ->assertSeeText($payload['body']);
        $this->assertSame($payload['submission_token'], $retryPage->viewData('submissionToken'));
        $this->assertDatabaseCount('tickets', 1);

        $response = $this->post(route('citizen.help.store'), $payload);
        $helpTicket = Ticket::whereNull('service_request_id')->sole();
        $response->assertRedirect($helpTicket->citizenUrl());
        $this->post(route('citizen.help.store'), $payload)->assertRedirect($helpTicket->citizenUrl());
        $this->assertDatabaseCount('tickets', 2);
        $this->assertSame(Ticket::CLOSED, $applicationTicket->refresh()->status);
        $this->assertSame($citizen->id, $helpTicket->user_id);
        $this->assertSame(route('admin.tickets.show', $helpTicket), $admin->unreadNotifications()->sole()->data['url']);

        $this->actingAs($admin)->get(route('admin.tickets.show', $helpTicket))->assertOk()
            ->assertSeeText('Request ID: '.$application->reference_number)
            ->assertSeeText('Reason: Download or print')
            ->assertSeeText($payload['body'])
            ->assertDontSeeText('INJECTED-REFERENCE');
    }

    public function test_application_context_requires_the_citizens_own_closed_ticket(): void
    {
        $citizen = User::factory()->create(['role' => 'citizen']);
        $other = User::factory()->create(['role' => 'citizen']);
        $application = ServiceRequest::factory()->for($citizen)->create(['status' => ServiceRequest::APPROVED]);
        $document = IssuedDocument::factory()->for($application)->create();
        $document->blockchainRecord()->create(['recorded_at' => now()]);
        $context = ['application' => $application->reference_number];
        $form = route('citizen.help.create', $context);

        $this->actingAs($citizen)->get($form)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->postJson(route('citizen.help.store'), $context)->assertNotFound();

        $ticket = $application->ticket()->create(['user_id' => $citizen->id, 'status' => Ticket::OPEN]);
        $this->get($form)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->postJson(route('citizen.help.store'), $context)->assertNotFound();

        $ticket->update(['status' => Ticket::CLOSED]);
        $this->actingAs($other)->get($form)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->postJson(route('citizen.help.store'), $context)->assertNotFound();
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_citizen_ticket_conversation_paginates_older_messages(): void
    {
        $owner = User::factory()->create(['role' => 'citizen']);
        $application = ServiceRequest::factory()->create(['user_id' => $owner->id]);
        $ticket = $application->ticket()->create(['user_id' => $owner->id]);

        foreach (range(1, 51) as $number) {
            $ticket->messages()->create([
                'user_id' => $owner->id,
                'body' => sprintf('citizen-thread-message-%03d', $number),
            ]);
        }

        $this->actingAs($owner)
            ->get(route('citizen.tickets.show', $application))
            ->assertOk()
            ->assertSee('citizen-thread-message-051')
            ->assertDontSee('citizen-thread-message-001')
            ->assertSee('aria-label="Older messages"', false)
            ->assertSee('page=2');

        $this->get(route('citizen.tickets.show', ['serviceRequest' => $application, 'page' => 2]))
            ->assertOk()
            ->assertSee('citizen-thread-message-001')
            ->assertSee('aria-label="Newer messages"', false)
            ->assertDontSee('citizen-thread-message-051');
    }

    public function test_application_ticket_accepts_an_image_and_caption_only_while_open(): void
    {
        Storage::fake('supabase');
        $owner = User::factory()->create(['role' => 'citizen']);
        $application = ServiceRequest::factory()->create(['user_id' => $owner->id]);
        $ticket = $application->ticket()->create(['user_id' => $owner->id]);
        $url = route('citizen.tickets.reply', $application);

        $this->actingAs($owner)->post($url, [
            'body' => 'Supporting photo',
            'attachment' => UploadedFile::fake()->image('photo.png'),
        ])->assertRedirect(route('citizen.tickets.show', $application));

        $message = $ticket->messages()->where('is_system', false)->sole();
        $this->assertSame('Supporting photo', $message->body);
        $this->get(route('tickets.attachment', $message))->assertDownload('photo.png');

        $ticket->update(['status' => Ticket::CLOSED]);
        $this->post($url, ['attachment' => UploadedFile::fake()->image('another.png')])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->assertSame(1, $ticket->messages()->count());
    }

    public function test_invalid_submissions_leave_no_ticket(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'citizen']));
        $this->post(route('citizen.help.store'))->assertSessionHasErrors('body');
        $this->post(route('citizen.help.store'), [
            'attachment' => UploadedFile::fake()->createWithContent('sample.html', '<html></html>'),
        ])->assertSessionHasErrors('attachment');
        $this->post(route('citizen.help.store'), [
            'service' => 'Barangay Clearance',
            'body' => 'Can I follow up on my request?',
        ])->assertSessionHasErrors(['service' => 'Select a reason from the list.']);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_ticket_pages_accept_an_image_and_keep_the_preview_private(): void
    {
        Storage::fake('supabase');
        $owner = User::factory()->create(['role' => 'citizen']);
        $this->actingAs($owner)->get(route('citizen.help.index'))->assertOk()
            ->assertSee(route('citizen.help.create'))->assertSee(route('citizen.help.tickets'));
        $this->get(route('citizen.help.create'))->assertOk()->assertSee('Submit a Help Request')
            ->assertSee($owner->email)->assertSee('Select a reason...')
            ->assertSee('What do you need help with?')
            ->assertSee('value="Status or delay"', false)
            ->assertSee('value="Other"', false)
            ->assertDontSee('value="Barangay Clearance"', false);
        $response = $this->post(route('citizen.help.store'), [
            'first_name' => 'Maria',
            'last_name' => 'Dela Cruz',
            'email' => $owner->email,
            'service' => 'Verify a document',
            'body' => 'Please check my permit',
            'attachment' => UploadedFile::fake()->image('photo.png'),
        ], ['Accept' => 'application/json']);
        $ticket = Ticket::sole();
        $response->assertOk()->assertJsonPath('url', $ticket->citizenUrl());
        $preview = route('tickets.attachment', ['message' => $ticket->messages()->where('is_system', false)->sole(), 'preview' => 1]);
        $this->get($ticket->citizenUrl())->assertOk()->assertSee('src="'.e($preview).'"', false)
            ->assertSeeInOrder(['Reason: Verify a document', 'Purpose: Please check my permit', 'A reply may take some time.']);
        $this->assertSame("Reason: Verify a document\n\nPurpose: Please check my permit", $ticket->messages()->where('is_system', false)->sole()->body);
        $this->post(route('citizen.help.reply', $ticket), ['body' => 'Thank you'])->assertRedirect();
        $this->assertSame(1, $ticket->messages()->where('is_system', true)->count());
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs(User::factory()->create(['role' => 'citizen']))->get($preview)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
    }
}
