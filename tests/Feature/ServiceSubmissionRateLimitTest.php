<?php

namespace Tests\Feature;

use App\Models\CitizenProfile;
use App\Models\IdentityVerification;
use App\Models\ServiceRequest;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceSubmissionRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_submissions_are_limited_per_user_and_return_a_friendly_429(): void
    {
        Storage::fake('supabase');

        $citizen = $this->verifiedCitizen('first');
        $submissionRoute = route('citizen.barangay-clearance.store');

        $this->actingAs($citizen)
            ->post($submissionRoute, $this->validSubmission())
            ->assertRedirect(route('citizen.applications'))
            ->assertSessionHas('success');

        for ($attempt = 1; $attempt < 5; $attempt++) {
            $this->actingAs($citizen)
                ->post($submissionRoute, $this->validSubmission())
                ->assertRedirect(route('citizen.services'))
                ->assertSessionHas('error');
        }

        $this->actingAs($citizen)
            ->post($submissionRoute, $this->validSubmission())
            ->assertTooManyRequests()
            ->assertSee('Too many service applications were submitted in a short time.');

        $anotherCitizen = $this->verifiedCitizen('second');

        $this->actingAs($anotherCitizen)
            ->post($submissionRoute, $this->validSubmission())
            ->assertRedirect(route('citizen.applications'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('service_requests', 2);
    }

    public function test_citizens_can_preview_each_reference_certificate(): void
    {
        $this->withoutVite();
        $this->actingAs($this->verifiedCitizen('preview'));

        foreach (array_keys(config('barangay_services.services')) as $slug) {
            $response = $this->get(route('citizen.'.$slug))->assertOk()
                ->assertSeeInOrder(['data-panel="1"', 'data-panel="2"', 'Preview your document', 'data-panel="3"', 'Review and confirmation'], false)
                ->assertDontSee('data-panel="4"', false)
                ->assertSee('id="back-button" href="'.route('citizen.services').'"', false)
                ->assertSee('>Back</a>', false)
                ->assertSee('application-privacy-consent-dialog')
                ->assertDontSee('/admin/permits/walk-in');

            $response->assertSee('profile_email')->assertSee('profile_date_of_birth')
                ->assertDontSee('profile_status')->assertDontSee('profile_consent_ip');
            $this->assertSame(2, substr_count($response->getContent(), 'Personal Information'));

            if ($slug === 'certificate-of-indigency') {
                $response->assertDontSee('Supporting documents')->assertDontSee('type="file"', false);
            } else {
                $response->assertSee('Supporting documents')->assertSee('type="file"', false);
            }

            $response->assertSee('Draft certificate preview')->assertSee('header_permit_new.png');

            if ($slug === 'certificate-of-residency') {
                $response->assertSee('CERTIFICATE OF RESIDENCY', false)
                    ->assertSee('[[purpose]]', false)
                    ->assertDontSee('[[resident_since]]', false);
            } elseif ($slug === 'cedula') {
                $response->assertSee('COMMUNITY TAX CERTIFICATE', false)
                    ->assertSee('[[occupation]]', false)
                    ->assertDontSee('[[purpose]]', false)
                    ->assertDontSee('[[resident_since]]', false);
            }
        }
    }

    public function test_barangay_clearance_offers_year_only_choices_and_preserves_the_selected_year(): void
    {
        $this->withoutVite();
        $this->actingAs($this->verifiedCitizen('residency-year'));
        $form = route('citizen.barangay-clearance');
        $store = route('citizen.barangay-clearance.store');
        $currentYear = (int) date('Y');

        foreach ([(string) ($currentYear + 1), '2015-01-01'] as $invalidYear) {
            $this->from($form)->post($store, array_replace($this->validSubmission(), ['resident_since' => $invalidYear]))
                ->assertRedirect($form)
                ->assertSessionHasErrors('resident_since');
        }

        $this->from($form)->post($store, array_replace($this->validSubmission(), ['resident_since' => '2015', 'agree_truth' => '0']))
            ->assertRedirect($form)
            ->assertSessionHasErrors('agree_truth')
            ->assertSessionDoesntHaveErrors('resident_since');

        $response = $this->get($form)->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $picker = '//select[@id="f-resident_since" and @name="resident_since" and @required]';
        $options = [];
        foreach ($xpath->query($picker.'/option') as $option) {
            $options[] = $option->getAttribute('value');
        }

        $this->assertSame(['', ...array_map('strval', range($currentYear, 1000))], $options);
        $this->assertSame('2015', $xpath->evaluate('string('.$picker.'/option[@selected]/@value)'));
    }

    public function test_business_clearance_checks_the_requirements_for_each_application_type(): void
    {
        Storage::fake('supabase');
        $this->actingAs($this->verifiedCitizen('business'));
        $url = route('citizen.business-clearance.store');
        $fields = [
            'business_name' => 'Sample Store',
            'business_address' => '12 Main Street',
            'business_owner_name' => 'Maria Reyes',
            'business_type' => 'Single proprietor',
            'nature_of_business' => 'Retailer',
            'business_contact_number' => '09171234567',
            'agree_truth' => '1',
            'requirements' => ['business_registration' => UploadedFile::fake()->create('dti.pdf', 10, 'application/pdf')],
        ];

        $this->post($url, $fields + ['application_type' => 'Renewal'])
            ->assertSessionHasErrors('requirements.old_clearance');
        $this->post($url, $fields + ['application_type' => 'New application'])
            ->assertSessionHasErrors('paid_up_capital');
        $this->post($url, $fields + ['application_type' => 'New application', 'paid_up_capital' => '12500.50'])
            ->assertRedirect(route('citizen.applications'))
            ->assertSessionHas('success');
    }

    public function test_indigency_accepts_a_specified_purpose_without_uploads(): void
    {
        $this->actingAs($this->verifiedCitizen('indigency'));
        $url = route('citizen.certificate-of-indigency.store');
        $fields = ['purpose' => 'Others', 'agree_truth' => '1'];

        $this->post($url, $fields)->assertSessionHasErrors('purpose_other');
        $this->post($url, $fields + ['purpose_other' => 'School supplies'])
            ->assertRedirect(route('citizen.applications'));
        $this->assertDatabaseHas('service_requests', ['purpose' => 'School supplies']);
    }

    public function test_cedula_validates_contact_number_and_saves_application(): void
    {
        Storage::fake('supabase');
        $this->actingAs($this->verifiedCitizen('cedula'));
        $url = route('citizen.cedula.store');
        $fields = [
            'occupation' => 'Teacher',
            'annual_income' => 'Others',
            'annual_income_other' => '350000.50',
            'agree_truth' => '1',
            'requirements' => ['valid_id' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf')],
        ];

        $this->post($url, $fields + ['contact_number' => 'invalid'])
            ->assertSessionHasErrors('contact_number');

        $this->get(route('citizen.cedula'))->assertOk()
            ->assertSee('autocomplete="tel-national"', false)
            ->assertSee('name="annual_income"', false)
            ->assertSee('Gross annual income (PHP) (required)')
            ->assertSeeInOrder(['₱10,000', '₱20,000', '₱30,000', '₱40,000', '₱50,000', 'Others'])
            ->assertSee('value="Others" selected', false)
            ->assertSee('value="350000.50"', false);

        $this->post($url, $fields + ['contact_number' => '9171234567'])
            ->assertRedirect(route('citizen.applications'))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('service_requests', [
            'service_type' => 'community_tax_certificate',
            'purpose' => 'Community tax certificate for Teacher',
            'contact_number' => '+639171234567',
        ]);
        $this->assertSame('350000.50', ServiceRequest::sole()->details['annual_income']);
    }

    public function test_cedula_accepts_a_preset_income(): void
    {
        Storage::fake('supabase');
        $this->actingAs($this->verifiedCitizen('cedula-income'))
            ->post(route('citizen.cedula.store'), [
                'occupation' => 'Teacher',
                'contact_number' => '9171234567',
                'annual_income' => '50000',
                'agree_truth' => '1',
                'requirements' => ['valid_id' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf')],
            ])->assertSessionHasNoErrors()->assertRedirect(route('citizen.applications'));

        $this->assertSame('50000', ServiceRequest::sole()->details['annual_income']);
    }

    public function test_cedula_requires_gross_annual_income(): void
    {
        $this->actingAs($this->verifiedCitizen('cedula-income-required'));
        $url = route('citizen.cedula.store');
        $fields = [
            'occupation' => 'Teacher',
            'contact_number' => '9171234567',
            'agree_truth' => '1',
            'requirements' => ['valid_id' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf')],
        ];

        $this->post($url, $fields)->assertSessionHasErrors('annual_income');
        $this->post($url, $fields + ['annual_income' => ''])->assertSessionHasErrors('annual_income');
        $this->assertDatabaseCount('service_requests', 0);
    }

    public function test_cedula_validates_the_income_selection_and_custom_amount(): void
    {
        $this->actingAs($this->verifiedCitizen('cedula-income-validation'));
        $url = route('citizen.cedula.store');
        $fields = [
            'occupation' => 'Teacher',
            'contact_number' => '9171234567',
            'agree_truth' => '1',
            'requirements' => ['valid_id' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf')],
        ];

        $this->post($url, $fields + ['annual_income' => '75000'])->assertSessionHasErrors('annual_income');
        foreach ([null, '50000', '60000.001', 'unknown'] as $other) {
            $this->post($url, $fields + ['annual_income' => 'Others', 'annual_income_other' => $other])
                ->assertSessionHasErrors(['annual_income_other' => 'Enter an amount over ₱50,000 with up to two decimal places.']);
        }

        $this->assertDatabaseCount('service_requests', 0);
    }

    private function verifiedCitizen(string $suffix): User
    {
        $citizen = User::factory()->create([
            'role' => 'citizen',
        ]);

        CitizenProfile::create([
            'user_id' => $citizen->id,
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

        $citizen->identityVerifications()->create([
            'status' => IdentityVerification::VERIFIED,
            'document_type' => 'Philippine National ID',
            'document_path' => "identity-documents/{$suffix}/id.pdf",
        ]);

        return $citizen;
    }

    private function validSubmission(): array
    {
        return [
            'purpose' => 'Employment',
            'requirements' => ['valid_id' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf')],
            'resident_since' => 2015,
            'contact_number' => '09171234567',
            'id_presented' => 'SSS',
            'agree_truth' => '1',
        ];
    }
}
