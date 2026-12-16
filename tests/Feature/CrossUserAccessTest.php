<?php

namespace Tests\Feature;

use App\Models\DataSubjectRequest;
use App\Models\IdentityVerification;
use App\Models\IssuedDocument;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SupabaseStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CrossUserAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $viewer;

    private ServiceRequest $permit;

    private IdentityVerification $identity;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('supabase');
        Storage::fake('local');
        [$this->owner, $this->viewer] = User::factory()->count(2)->create(['role' => 'citizen']);
        foreach ([$this->viewer, $this->owner] as $user) {
            $this->identity = IdentityVerification::factory()->for($user)->create([
                'status' => IdentityVerification::VERIFIED,
                'document_type' => 'Philippine National ID',
                'document_path' => "identity/{$user->id}/front.jpg",
                'document_back_key' => "identity/{$user->id}/back.jpg",
                'selfie_path' => "identity/{$user->id}/selfie.jpg",
            ]);
        }
        $this->permit = ServiceRequest::factory()->for($this->owner)->create(['status' => ServiceRequest::APPROVED]);
        $this->actingAs($this->viewer);
    }

    public function test_private_records_and_writes_are_denied_to_another_verified_citizen(): void
    {
        $this->mock(SupabaseStorage::class)->shouldReceive('temporaryUrl')->times(3)->andReturn('https://example.test/signed');
        $permit = $this->permit;
        $pending = ServiceRequest::factory()->for($this->owner)->create();
        $document = IssuedDocument::factory()->create(['service_request_id' => $permit->id]);
        $payment = Payment::create([
            'service_request_id' => $permit->id, 'submitted_by' => $this->owner->id,
            'status' => 'paid', 'method' => 'cash', 'amount' => 1000, 'reviewed_at' => now(),
        ]);
        $records = [$pending, $permit, $payment, $document, $this->identity];
        $before = array_map(fn ($record) => $record->fresh()->getAttributes(), $records);
        foreach (['applications.show', 'documents.preview', 'payments.panel', 'resubmissions.edit'] as $page) {
            $this->getJson(route('citizen.'.$page, $permit))->assertNotFound();
        }
        foreach (['document', 'document_back', 'selfie'] as $type) {
            $this->getJson(route('citizen.identity-verification.file', [$this->identity, 'type' => $type]))->assertNotFound();
        }
        $this->getJson(route('citizen.payments.receipt', $payment))->assertNotFound();
        $this->postJson(route('citizen.applications.cancel', $pending), ['cancellation_reason' => 'Withdraw this request'])->assertNotFound();
        $this->postJson(route('citizen.applications.print', $permit), ['document_uuid' => $document->document_uuid])->assertNotFound();
        $this->postJson(route('citizen.payments.store', $permit))->assertNotFound();
        $this->postJson(route('citizen.resubmissions.submit', $permit))->assertNotFound();
        $this->postJson(route('citizen.documents.reissue', $document))->assertNotFound();
        $this->postJson(route('citizen.identity-verification.resubmit', $this->identity))->assertForbidden();
        $this->assertSame($before, array_map(fn ($record) => $record->fresh()->getAttributes(), $records));
        $this->assertDatabaseCount('service_requests', 2);
        $this->assertDatabaseCount('payments', 1);
        $this->actingAs($this->owner)->get(route('citizen.applications.show', $permit))->assertOk()->assertSee($permit->reference_number);
        $this->get(route('citizen.documents.preview', $permit))->assertOk();
        foreach (['document', 'document_back', 'selfie'] as $type) {
            $this->get(route('citizen.identity-verification.file', [$this->identity, 'type' => $type]))->assertRedirect('https://example.test/signed');
        }
    }

    public function test_profile_edits_and_new_applications_use_the_signed_in_citizen(): void
    {
        Notification::fake();
        $details = [
            'date_of_birth' => '1990-01-01', 'address' => '1 Main Street, San Luis', 'barangay' => 'San Luis',
            'civil_status' => 'Single', 'nationality' => 'Filipino', 'gender' => 'Female', 'place_of_birth' => 'San Luis',
            'city_municipality' => 'Antipolo', 'province' => 'Rizal', 'zip_code' => '1870',
        ];
        $ownerProfile = $this->owner->citizenProfile()->create($details);
        $viewerProfile = $this->viewer->citizenProfile()->create($details);
        $before = $ownerProfile->fresh()->getAttributes();
        $foreign = ['user_id' => $this->owner->id, 'citizen_profile_id' => $ownerProfile->id, 'applicant_name' => $this->owner->name];
        $this->put(route('citizen.profile.update'), $foreign + ['occupation' => 'Teacher'] + $details)
            ->assertRedirect(route('citizen.profile'))->assertSessionHasNoErrors();
        $this->assertSame('Teacher', $viewerProfile->fresh()->occupation);
        $this->post(route('citizen.certificate-of-indigency.store'), $foreign + [
            'purpose' => 'Others', 'purpose_other' => 'School supplies', 'agree_truth' => '1',
        ])->assertRedirect(route('citizen.applications'))->assertSessionHasNoErrors();
        $created = ServiceRequest::where('purpose', 'School supplies')->sole();
        $this->assertSame($this->viewer->id, $created->user_id);
        $this->assertSame($viewerProfile->id, $created->citizen_profile_id);
        $this->assertSame($this->viewer->name, $created->applicant_name);
        $this->assertSame($before, $ownerProfile->fresh()->getAttributes());
        $this->actingAs($this->owner)->getJson(route('citizen.applications.show', $created))->assertNotFound();
    }

    public function test_lists_profile_notifications_and_privacy_follow_the_session(): void
    {
        $notice = $this->owner->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\ServiceRequestApproved',
            'data' => ['title' => 'Private owner alert', 'message' => 'Private message', 'url' => route('citizen.documents')],
        ]);
        foreach (['dashboard', 'applications', 'documents', 'payments.index', 'profile', 'identity-verification', 'notifications',
            'dashboard.sections.recent', 'applications.sections.table', 'documents.sections.table', 'payments.sections.table'] as $page) {
            $this->get(route('citizen.'.$page, ['user_id' => $this->owner->id, 'full' => 1]))
                ->assertOk()->assertDontSee($this->permit->reference_number)->assertDontSee($this->owner->email)->assertDontSee('Private owner alert');
        }
        $this->postJson(route('citizen.notifications.read', $notice->id))->assertNotFound();
        $this->post(route('citizen.notifications.read-all'))->assertRedirect();
        $this->assertNull($notice->fresh()->read_at);
        Notification::fake();
        $this->post(route('citizen.privacy-request'), [
            'user_id' => $this->owner->id, 'type' => 'access', 'current_password' => 'password',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($this->viewer->id, DataSubjectRequest::sole()->user_id);
        $this->actingAs($this->owner)->get(route('citizen.notifications'))->assertOk()->assertSee('Private owner alert');
    }

    public function test_ticket_conversations_photos_and_files_are_private(): void
    {
        $help = Ticket::create(['user_id' => $this->owner->id, 'status' => Ticket::OPEN]);
        $linked = $this->permit->ticket()->firstOrCreate([], ['user_id' => $this->owner->id, 'status' => Ticket::OPEN]);
        $message = $help->messages()->create([
            'user_id' => $this->owner->id, 'body' => 'Private ticket text',
            'attachment_path' => 'tickets/private.png', 'attachment_name' => 'private.png',
        ]);
        Storage::disk('supabase')->put($message->attachment_path, 'Private file');
        $file = route('tickets.attachment', $message);
        $photo = route('tickets.participants.photo', [$help, $this->owner]);
        $this->get(route('citizen.help.tickets'))->assertOk()->assertDontSee('Private ticket text');
        $this->getJson($file)->assertNotFound();
        $this->getJson($photo)->assertNotFound();
        foreach (['help' => $help, 'tickets' => $this->permit] as $module => $record) {
            $this->getJson(route("citizen.$module.show", $record))->assertNotFound();
            $this->postJson(route("citizen.$module.reply", $record), ['body' => 'Unauthorized reply'])->assertNotFound();
        }
        $this->assertSame(1, $help->messages()->count());
        $this->assertSame(0, $linked->messages()->count());
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['users.view']]))->getJson($file)->assertForbidden();
        $this->getJson($photo)->assertForbidden();
        $this->actingAs($this->owner)->get($file)->assertOk()->assertStreamedContent('Private file');
    }

    public function test_staff_permissions_are_independent_and_citizens_cannot_enter_admin_modules(): void
    {
        $restricted = User::factory()->create(['role' => 'staff', 'permissions' => []]);
        $directory = User::factory()->create(['role' => 'staff', 'permissions' => ['users.view']]);
        $paths = ['residents', 'permits', 'permits/'.$this->permit->id, 'payments', 'payments/settings',
            'identity-verification', 'identity-verification/'.$this->identity->id.'/document',
            'tickets', 'contact-messages', 'document-authentication', 'blockchain-ledger', 'smart-contracts',
            'reports', 'audit-logs', 'exports/reports', 'users/'.$directory->id.'/permissions'];
        $before = $this->owner->fresh()->getAttributes();
        foreach ([$this->viewer, $restricted, $directory] as $actor) {
            $this->actingAs($actor);
            foreach ($paths as $path) {
                $this->getJson('/admin/'.$path)->assertForbidden();
            }
            $this->patchJson('/admin/users/'.$this->owner->id.'/status', ['status' => 'suspended'])->assertForbidden();
            $this->postJson('/admin/permits/'.$this->permit->id.'/approve')->assertForbidden();
            $this->postJson('/admin/identity-verification/'.$this->identity->id.'/approve')->assertForbidden();
            if ($actor !== $directory) {
                $this->getJson('/admin/users')->assertForbidden();
            }
            if ($actor->isStaff()) {
                $this->getJson(route('citizen.profile'))->assertForbidden();
                $this->getJson(route('citizen.applications.show', $this->permit))->assertForbidden();
            }
        }
        $this->assertSame($before, $this->owner->fresh()->getAttributes());
        $this->actingAs($directory)->get('/admin/users')->assertOk();
        $notice = $restricted->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\ServiceRequestApproved', 'data' => [],
        ]);
        $this->postJson(route('admin.notifications.read', $notice->id))->assertNotFound();
        $this->postJson(route('admin.notifications.read-all'))->assertOk();
        $this->assertNull($notice->fresh()->read_at);
        $this->actingAs($restricted)->postJson(route('admin.notifications.read', $notice->id))->assertOk();
        $this->assertNotNull($notice->fresh()->read_at);
    }

    public function test_every_portal_route_requires_authentication_and_the_correct_role(): void
    {
        $checked = 0;
        foreach (app('router')->getRoutes() as $route) {
            $roles = match (explode('/', $route->uri())[0]) {
                'admin' => 'role:admin,staff',
                'citizen' => 'role:citizen',
                default => null,
            };
            if ($roles !== null) {
                $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
                $this->assertContains($roles, $route->gatherMiddleware(), $route->uri());
                $checked++;
            }
        }
        $this->assertGreaterThan(0, $checked);
    }
}
