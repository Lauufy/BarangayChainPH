<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Models\CitizenProfile;
use App\Models\IssuedDocument;
use App\Models\ServiceFee;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\CitizenSubmissionReceived;
use App\Services\AuditLogger;
use App\Services\PaymentService;
use App\Services\ServiceRequestEligibility;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/** The citizen application wizard. Each service is defined in config/barangay_services.php. */
class ServiceApplicationController extends Controller
{
    private const DISK = 'supabase';

    private const MAX_FILE_KB = 10240; // 10 MB

    public function __construct(private ServiceRequestEligibility $eligibility) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('citizen.services.index', [
            'identityStatus' => $user->identityStatus(),
            'verified' => $user->isIdentityVerified(),
            'blockers' => $this->eligibility->blockers($user),
        ]);
    }

    public function create(Request $request, string $slug): View|RedirectResponse
    {
        $service = $this->service($slug);
        $user = $request->user();
        $profile = $user->citizenProfile;
        $blocker = $this->eligibility->blockers($user, $service['type'])->get($service['type']);

        if ($blocker !== null) {
            return $this->serviceBlocked($blocker['message']);
        }

        $applicant = $this->applicant($user);

        if ($applicant === null) {
            return $this->profileIncomplete();
        }

        $errorKeys = $request->session()->get('errors')?->getBag('default')->keys() ?? [];

        return view('citizen.service-requests.create', [
            'fee' => ServiceFee::where('service_type', $service['type'])->first(),
            'slug' => $slug,
            'service' => $service,
            'steps' => ['Application form', 'Permit preview', 'Review and submit'],
            'startStep' => $errorKeys === ['agree_truth'] ? 3 : 1,
            'personalInfo' => array_filter([
                'Name' => $applicant['name'],
                'Date of birth' => $profile->date_of_birth->format('M j, Y'),
                'Age' => $applicant['age'],
                'Place of birth' => $profile->place_of_birth,
                'Civil status' => $profile->civil_status,
                'Gender' => $profile->gender,
                'Nationality' => $profile->nationality,
                'Religion' => $profile->religion,
                'Occupation' => $profile->occupation,
                'Email' => $user->email,
                'Phone' => $user->phone,
                'Address' => $applicant['address'],
                'House number' => $profile->house_number,
                'Street' => $profile->street,
                'Barangay' => $profile->barangay,
                'City / Municipality' => $profile->city_municipality,
                'Province' => $profile->province,
                'ZIP code' => $profile->zip_code,
            ], filled(...)),
            'fields' => $this->formFields($service, $user),
            'maxMb' => self::MAX_FILE_KB / 1024,
            'adminAssisted' => false,
            'formAction' => route('citizen.'.$slug.'.store'),
            'backUrl' => route('citizen.services'),
        ]);
    }

    public function store(Request $request, string $slug): RedirectResponse|JsonResponse
    {
        $service = $this->service($slug);
        $user = $request->user();

        // Second safety check, in case the route middleware is ever changed
        if (! $user->isIdentityVerified()) {
            return redirect()
                ->route('citizen.identity-verification')
                ->with('warning', 'Please verify your identity before applying.');
        }

        $blocker = $this->eligibility->blockers($user, $service['type'])->get($service['type']);
        if ($blocker !== null) {
            return $this->submissionBlocked($request, $blocker['message']);
        }

        // Applicant details always come from the verified profile, never from the form
        $applicant = $this->applicant($user);

        if ($applicant === null) {
            return $this->profileIncomplete();
        }

        $data = $request->validate(
            $this->rules($service),
            $this->messages($service),
            $this->attributes($service)
        );

        [$details, $purpose] = $this->resolveDetails($service, $data);
        if ($service['type'] === ServiceRequest::BARANGAY_CLEARANCE) {
            $details['birthdate'] = $user->citizenProfile->date_of_birth->toDateString();
            $details['birthplace'] = $user->citizenProfile->place_of_birth;
        }
        if (in_array($service['type'], [ServiceRequest::BARANGAY_CLEARANCE, ServiceRequest::CERTIFICATE_OF_INDIGENCY], true)) {
            $details['nationality'] = $user->citizenProfile->nationality;
        }

        $storedPaths = []; // so uploaded files can be removed if the save fails

        try {
            $serviceRequest = $this->persistApplication(
                $request,
                $service,
                $user->citizenProfile,
                $user,
                $applicant,
                $details,
                $purpose,
                ['submission_channel' => 'online'],
                $storedPaths
            );
        } catch (Throwable $e) {
            report($e);
            $this->deleteFiles($storedPaths);

            return back()->withInput()->with('error', 'Your application could not be submitted. Please try again.');
        }

        if (is_string($serviceRequest)) {
            return $this->submissionBlocked($request, $serviceRequest);
        }

        $this->notifyAdmins($applicant['name'], $serviceRequest);

        return redirect()
            ->route('citizen.applications')
            ->with('success', "Your request {$serviceRequest->reference_number} was submitted for barangay processing.");
    }

    public function storeReissue(Request $request, IssuedDocument $document): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $original = ServiceRequest::query()->visibleToCitizen($user)->findOrFail($document->service_request_id);
        $document->setRelation('serviceRequest', $original);
        $status = $this->eligibility->reissueStatus($user, $document);
        if ($status !== null) {
            return $this->reissueFailure($request, $status, 409);
        }

        $applicant = $this->applicant($user);
        if ($applicant === null) {
            return $this->reissueFailure($request, 'Complete your citizen profile before requesting a reissue.', 422);
        }

        $data = $request->validate([
            'contact_number' => ['required', Phone::rule()],
            'address' => ['required', 'string', 'max:500'],
            'purpose' => ['required', 'string', Rule::in($this->eligibility->reissuePurposes($original))],
            'other_purpose' => ['exclude_unless:purpose,Other', 'required', 'string', 'max:500'],
            'reissue_reason' => ['required', 'string', 'max:1000'],
            'requirements.reissue_support' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:'.self::MAX_FILE_KB],
            'agree_truth' => ['accepted'],
        ], attributes: [
            'requirements.reissue_support' => 'supporting file',
            'agree_truth' => 'confirmation',
        ]);

        $contact = Phone::normalize($data['contact_number']);
        $purpose = $data['other_purpose'] ?? $data['purpose'];
        $details = array_replace($original->details ?? [], [
            'purpose' => $purpose,
            'reissue_reason' => $data['reissue_reason'],
        ]);
        if (array_key_exists('contact_number', $details)) {
            $details['contact_number'] = $contact;
        }
        $service = $original->serviceConfig();
        $service['requirements'] = ['reissue_support' => 'Reissue supporting file'];
        $storedPaths = [];

        try {
            $reissue = $this->persistApplication(
                $request, $service, $user->citizenProfile, $user,
                array_replace($applicant, ['address' => $data['address'], 'contact_number' => $contact]),
                $details, $purpose,
                ['submission_channel' => 'online', 'request_type' => ServiceRequest::TYPE_REISSUE, 'original_issued_document_id' => $document->id],
                $storedPaths, $document
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->deleteFiles($storedPaths);

            return $this->reissueFailure($request, 'Your reissue request could not be submitted. Please try again.', 500);
        }

        if (is_string($reissue)) {
            return $this->reissueFailure($request, $reissue, 409);
        }

        $this->notifyAdmins($applicant['name'], $reissue);
        $message = "Your reissue request {$reissue->reference_number} was submitted for barangay processing.";
        $url = route('citizen.applications');
        $request->session()->flash('success', $message);

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'url' => $url], 201)
            : redirect()->to($url);
    }

    private function reissueFailure(Request $request, string $message, int $status): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : back()->withInput()->with('error', $message);
    }

    public function walkIn(Request $request): View
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $term = trim($filters['search'] ?? '');
        $like = '%'.mb_strtolower($term).'%';
        $residents = CitizenProfile::query()
            ->activeInRegistry()
            ->with('user')
            ->when($term !== '', fn ($query) => $query->where(function ($query) use ($like): void {
                $query->whereRaw('LOWER(resident_number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(full_name) LIKE ?', [$like])
                    ->orWhereHas('user', fn ($users) => $users->whereRaw('LOWER(name) LIKE ?', [$like]));
            }))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.permits.walk-in.index', compact('residents', 'term'));
    }

    public function walkInServices(CitizenProfile $resident): View
    {
        abort_if($resident->superseded_by_profile_id !== null, 404);

        return view('admin.permits.walk-in.services', [
            'resident' => $resident->load('user'),
            'services' => config('barangay_services.services'),
            'profileComplete' => $resident->hasCompleteDetails() && $resident->age() !== null,
        ]);
    }

    public function walkInCreate(CitizenProfile $resident, string $slug): View|RedirectResponse
    {
        abort_if($resident->superseded_by_profile_id !== null, 404);

        $service = $this->service($slug);
        if (! $resident->hasCompleteDetails() || $resident->age() === null) {
            return redirect()->to($resident->directoryUrl(request()->user(), ['edit_resident' => $resident->id, 'return_to_walk_in' => 1]))
                ->with('warning', 'Complete the required resident profile details before starting this application.');
        }

        if ($this->pendingQuery($resident, $service)->exists()) {
            return redirect()->route('admin.permits.walk-in.services', $resident)
                ->with('error', 'This resident already has an open application for this service. Review the existing application before creating another.');
        }

        $applicant = $this->profileApplicant($resident);
        $errorKeys = request()->session()->get('errors')?->getBag('default')->keys() ?? [];

        return view('citizen.service-requests.create', [
            'slug' => $slug,
            'service' => $service,
            'steps' => ['Application form', 'Permit preview', 'Review and submit'],
            'startStep' => $errorKeys === ['agree_truth'] ? 3 : 1,
            'personalInfo' => $this->personalInfo($resident, $applicant),
            'fields' => $this->formFields($service, [
                'name' => $applicant['name'],
                'phone' => $applicant['contact_number'],
                'citizenProfile' => $resident,
            ]),
            'maxMb' => self::MAX_FILE_KB / 1024,
            'adminAssisted' => true,
            'walkInResident' => $resident,
            'formAction' => route('admin.permits.walk-in.store', [$resident, $slug]),
            'backUrl' => route('admin.permits.walk-in.services', $resident),
            'backTitle' => 'Choose service',
            'verificationMethods' => [
                'original_id_seen' => 'Original government ID inspected',
                'barangay_record_checked' => 'Barangay record checked',
            ],
        ]);
    }

    public function walkInStore(Request $request, CitizenProfile $resident, string $slug): RedirectResponse
    {
        abort_if($resident->superseded_by_profile_id !== null, 404);

        $service = $this->service($slug);
        if (! $resident->hasCompleteDetails() || $resident->age() === null) {
            return redirect()->to($resident->directoryUrl($request->user(), ['edit_resident' => $resident->id, 'return_to_walk_in' => 1]))
                ->with('warning', 'Complete the required resident profile details before submitting this application.');
        }

        $formUrl = route('admin.permits.walk-in.create', [$resident, $slug]);
        try {
            $data = $request->validate([
                ...$this->rules($service),
                'verification_method' => ['required', Rule::in(['original_id_seen', 'barangay_record_checked'])],
                'consent_method' => ['required', Rule::in(['verbal', 'written'])],
                'resident_confirmed' => ['accepted'],
            ], [
                'resident_confirmed.accepted' => 'Confirm that the resident reviewed and confirmed the application details.',
            ] + $this->messages($service), $this->attributes($service));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($formUrl);
        }

        $applicant = $this->profileApplicant($resident);
        [$details, $purpose] = $this->resolveDetails($service, $data);
        if ($service['type'] === ServiceRequest::BARANGAY_CLEARANCE) {
            $details['birthdate'] = $resident->date_of_birth->toDateString();
            $details['birthplace'] = $resident->place_of_birth;
        }
        if (in_array($service['type'], [ServiceRequest::BARANGAY_CLEARANCE, ServiceRequest::CERTIFICATE_OF_INDIGENCY], true)) {
            $details['nationality'] = $resident->nationality;
        }

        $actor = $request->user();
        $now = now();
        $storedPaths = [];
        try {
            $serviceRequest = $this->persistApplication(
                $request,
                $service,
                $resident,
                $resident->user,
                $applicant,
                $details,
                $purpose,
                [
                    'submission_channel' => 'walk_in',
                    'submitted_by' => $actor->id,
                    'verification_method' => $data['verification_method'],
                    'identity_checked_by' => $actor->id,
                    'identity_checked_at' => $now,
                    'consent_method' => $data['consent_method'],
                    'consent_confirmed_by' => $actor->id,
                    'consent_confirmed_at' => $now,
                ],
                $storedPaths
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->deleteFiles($storedPaths);

            return redirect()->to($formUrl)->withInput()
                ->with('error', 'The application could not be submitted. Please try again.');
        }

        if (! $serviceRequest) {
            return redirect()->to($formUrl)->withInput()
                ->with('error', 'This resident already has an open application for this service. Review it before submitting another.');
        }

        $this->notifyAdmins($applicant['name'], $serviceRequest);

        return redirect()->route('admin.permits.walk-in.acknowledgment', $serviceRequest)
            ->with('success', 'Walk-in application submitted. Print the acknowledgment slip for the resident.');
    }

    public function acknowledgment(ServiceRequest $serviceRequest): View
    {
        abort_unless($serviceRequest->submission_channel === 'walk_in', 404);
        $serviceRequest->load(['citizenProfile', 'submitter']);

        return view('admin.permits.walk-in.acknowledgment', compact('serviceRequest'));
    }

    private function persistApplication(
        Request $request,
        array $service,
        CitizenProfile $profile,
        ?User $user,
        array $applicant,
        array $details,
        string $purpose,
        array $metadata,
        array &$storedPaths,
        ?IssuedDocument $reissueDocument = null,
    ): ServiceRequest|string|null {
        return DB::transaction(function () use ($request, $service, $profile, $user, $applicant, $details, $purpose, $metadata, &$storedPaths, $reissueDocument): ServiceRequest|string|null {
            $lockedUser = null;
            if ($user !== null) {
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            }

            // The stable resident row serializes submissions even when no matching request exists yet.
            $lockedProfile = CitizenProfile::query()->activeInRegistry()->lockForUpdate()->findOrFail($profile->id);
            if ($lockedProfile->user_id !== $user?->id) {
                throw new RuntimeException('Resident account changed during submission.');
            }

            if ($reissueDocument !== null) {
                $lockedDocument = IssuedDocument::query()->lockForUpdate()->findOrFail($reissueDocument->id);
                $original = ServiceRequest::query()->visibleToCitizen($lockedUser)->find($lockedDocument->service_request_id);
                if ($original === null) {
                    return 'This document is unavailable for reissue.';
                }
                $lockedDocument->setRelation('serviceRequest', $original);
                if (($status = $this->eligibility->reissueStatus($lockedUser, $lockedDocument)) !== null) {
                    return $status;
                }
            } elseif ($metadata['submission_channel'] === 'online') {
                $blocker = $this->eligibility->blockers($lockedUser, $service['type'])->get($service['type']);
                if ($blocker !== null) {
                    return $blocker['message'];
                }
            } elseif ($this->pendingQuery($lockedProfile, $service)->exists()) {
                return null;
            }

            $serviceRequest = ServiceRequest::create([
                'user_id' => $user?->id,
                'citizen_profile_id' => $lockedProfile->id,
                'reference_number' => 'BRGY-'.now()->format('YmdHis').'-'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                'service_type' => $service['type'],
                'applicant_name' => $applicant['name'],
                'address' => $applicant['address'],
                'age' => $applicant['age'],
                'civil_status' => $applicant['civil_status'],
                'contact_number' => $reissueDocument !== null ? $applicant['contact_number'] : ($details['contact_number'] ?? $details['business_contact_number'] ?? $applicant['contact_number']),
                'purpose' => $purpose,
                'details' => $details,
                'status' => ServiceRequest::PENDING,
                ...$metadata,
            ]);

            if (ServiceFee::where('service_type', $serviceRequest->service_type)->exists()) {
                app(PaymentService::class)->initialize($serviceRequest);
            }

            foreach ($service['requirements'] as $key => $label) {
                $file = $request->file("requirements.{$key}");
                if (! $file) {
                    continue;
                }
                $path = $file->store("service-requirements/{$serviceRequest->id}", self::DISK);
                if (! $path) {
                    throw new RuntimeException("The {$label} could not be stored.");
                }
                $storedPaths[] = $path;
                $serviceRequest->documents()->create([
                    'requirement_key' => $key,
                    'label' => $label,
                    'disk' => self::DISK,
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'size' => $file->getSize(),
                ]);
            }

            if ($user) {
                $serviceRequest->ticket()
                    ->create(['user_id' => $user->id])
                    ->messages()
                    ->create([
                        'body' => "Your request {$serviceRequest->reference_number} was submitted. The barangay will post updates here.",
                        'is_system' => true,
                    ]);
            }

            if ($reissueDocument !== null) {
                app(AuditLogger::class)->log('document_reissue_requested', $serviceRequest, newValues: [
                    'original_issued_document_id' => $reissueDocument->id,
                    'status' => ServiceRequest::PENDING,
                ], actor: $user);
            }

            return $serviceRequest;
        });
    }

    // Applicant (from the verified profile)

    /** @return array{name:string,age:int,address:string,civil_status:?string,contact_number:?string}|null */
    private function applicant(User $user): ?array
    {
        $profile = $user->citizenProfile;

        if (! $profile || ! $profile->hasCompleteDetails() || $profile->age() === null) {
            return null;
        }

        $address = $profile->address ?: $profile->full_address;

        return [
            'name' => $user->name,
            'age' => $profile->age(),
            'address' => $address,
            'civil_status' => $profile->civil_status,
            'contact_number' => $user->phone,
        ];
    }

    /** Step 2 fields with their defaults and old input already resolved. */
    private function formFields(array $service, User|array $user): array
    {
        return array_map(function (array $field) use ($user) {
            $key = $field['key'];
            $other = $field['other'] ?? false;

            return [
                'key' => $key,
                'label' => $field['label'],
                'type' => $field['type'],
                'options' => $this->fieldOptions($field),
                'required' => $field['required'] ?? true,
                'other' => $other,
                'otherInput' => $field['other_input'] ?? [],
                'when' => $field['when'] ?? null,
                'step' => $field['step'] ?? null,
                'wide' => $field['wide'] ?? false,
                'value' => old($key, isset($field['prefill']) ? data_get($user, $field['prefill']) : null),
                'otherValue' => old("{$key}_other"),
            ];
        }, $service['fields']);
    }

    /** Select options keyed by the submitted value. */
    private function fieldOptions(array $field): array
    {
        $options = $field['options'] ?? [];
        $options = array_is_list($options) ? array_combine($options, $options) : $options;

        return ($field['other'] ?? false) ? $options + ['Others' => 'Others'] : $options;
    }

    // Validation

    private function service(string $slug): array
    {
        return config("barangay_services.services.{$slug}") ?? abort(404);
    }

    private function rules(array $service): array
    {
        $rules = ['agree_truth' => ['accepted']];

        foreach ($service['fields'] as $field) {
            $key = $field['key'];
            $hasOther = $field['other'] ?? false;
            $rule = [($field['required'] ?? true) ? 'required' : 'nullable'];

            switch ($field['type']) {
                case 'number':
                    array_push($rule, 'integer', 'min:0', 'max:1000000');
                    break;
                case 'tel':
                    $rule[] = Phone::rule();
                    break;
                case 'email':
                    array_push($rule, 'email', 'max:255');
                    break;
                case 'textarea':
                    array_push($rule, 'string', 'max:1000');
                    break;
                case 'select':
                    $rule[] = Rule::in(array_keys($this->fieldOptions($field)));
                    break;
                default:
                    array_push($rule, 'string', 'max:255');
            }

            if (isset($field['rules'])) {
                $rule = [$rule[0], ...$field['rules']];
            }
            if (isset($field['when'])) {
                array_unshift($rule, 'exclude_unless:'.implode(',', $field['when']));
            }

            $rules[$key] = $rule;

            if ($hasOther) {
                $rules["{$key}_other"] = [
                    "required_if:{$key},Others",
                    'nullable',
                    ...($field['other_input']['rules'] ?? ['string', 'min:3', 'max:200']),
                ];
            }
        }

        foreach (array_keys($service['requirements']) as $key) {
            $rules["requirements.{$key}"] = [$service['requirement_rules'][$key] ?? 'required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:'.self::MAX_FILE_KB];
        }

        return $rules;
    }

    private function attributes(array $service): array
    {
        $attributes = [];

        foreach ($service['fields'] as $field) {
            $attributes[$field['key']] = strtolower($field['label']);
            $attributes["{$field['key']}_other"] = isset($field['other_input']) ? strtolower($field['other_input']['label']) : 'description';
        }

        return $attributes;
    }

    private function messages(array $service): array
    {
        $mb = self::MAX_FILE_KB / 1024;
        $messages = [
            'agree_truth.accepted' => 'Please confirm the information and acknowledge the privacy notice.',
        ];

        foreach ($service['fields'] as $field) {
            if (isset($field['other_input']['error'])) {
                $messages[$field['key'].'_other.*'] = $field['other_input']['error'];
            }
        }
        $messages['*_other.required_if'] = 'Please describe your answer.';

        foreach ($service['requirements'] as $key => $label) {
            $messages["requirements.{$key}.required"] = "Please upload: {$label}.";
            $messages["requirements.{$key}.mimes"] = "{$label} must be a JPG, PNG, or PDF file.";
            $messages["requirements.{$key}.max"] = "{$label} must not be larger than {$mb} MB.";
        }

        return $messages;
    }

    /** @return array{0: array<string,mixed>, 1: string} the saved details and the purpose text */
    private function resolveDetails(array $service, array $data): array
    {
        $details = [];

        foreach ($service['fields'] as $field) {
            $key = $field['key'];
            $value = $data[$key] ?? null;

            if ($field['type'] === 'tel') {
                $value = Phone::normalize($value);
            }

            // Use the typed answer when "Others" was chosen
            if (($field['other'] ?? false) && $value === 'Others') {
                $value = trim($data["{$key}_other"] ?? '');
            }

            $details[$key] = is_string($value) ? trim($value) : $value;
        }

        // Fill {field_key} placeholders in the purpose template
        $purpose = preg_replace_callback(
            '/\{(\w+)\}/',
            fn ($m) => (string) ($details[$m[1]] ?? ''),
            $service['purpose_template']
        );

        return [$details, mb_substr(trim($purpose), 0, 500)];
    }

    // Helpers

    /** Open requests for a resident starting a staff-assisted application. */
    private function pendingQuery(CitizenProfile $profile, array $service): Builder
    {
        return ServiceRequest::query()->where('citizen_profile_id', $profile->id)
            ->where('service_type', $service['type'])
            ->whereIn('status', [ServiceRequest::PENDING, ServiceRequest::PROCESSING, ServiceRequest::RESUBMISSION_REQUIRED]);
    }

    /** @return array{name:string,age:int,address:string,civil_status:?string,contact_number:?string} */
    private function profileApplicant(CitizenProfile $profile): array
    {
        return [
            'name' => $profile->full_name ?: $profile->user?->name ?: 'Resident',
            'age' => $profile->age(),
            'address' => $profile->address ?: $profile->full_address,
            'civil_status' => $profile->civil_status,
            'contact_number' => $profile->contact_phone ?: $profile->user?->phone,
        ];
    }

    private function personalInfo(CitizenProfile $profile, array $applicant): array
    {
        return array_filter([
            'Name' => $applicant['name'],
            'Date of birth' => $profile->date_of_birth?->format('M j, Y'),
            'Age' => $applicant['age'],
            'Place of birth' => $profile->place_of_birth,
            'Civil status' => $profile->civil_status,
            'Gender' => $profile->gender,
            'Nationality' => $profile->nationality,
            'Religion' => $profile->religion,
            'Occupation' => $profile->occupation,
            'Email' => $profile->contact_email ?: $profile->user?->email,
            'Phone' => $applicant['contact_number'],
            'Address' => $applicant['address'],
            'House number' => $profile->house_number,
            'Street' => $profile->street,
            'Barangay' => $profile->barangay,
            'City / Municipality' => $profile->city_municipality,
            'Province' => $profile->province,
            'ZIP code' => $profile->zip_code,
        ], filled(...));
    }

    private function deleteFiles(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                Storage::disk(self::DISK)->delete($path);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    // A failed notification must not break the submission
    private function notifyAdmins(string $applicantName, ServiceRequest $serviceRequest): void
    {
        try {
            $admins = User::where('role', 'admin')->get();

            if ($admins->isNotEmpty()) {
                Notification::send($admins, new CitizenSubmissionReceived(
                    $serviceRequest->isReissue() ? 'Permit reissue request' : 'New permit request',
                    "{$applicantName} submitted {$serviceRequest->reference_number} for review.",
                    route('admin.permits.show', $serviceRequest),
                ));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function submissionBlocked(Request $request, string $message): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], 409)
            : $this->serviceBlocked($message);
    }

    private function serviceBlocked(string $message): RedirectResponse
    {
        return redirect()
            ->route('citizen.services')
            ->with('error', $message);
    }

    private function profileIncomplete(): RedirectResponse
    {
        return redirect()
            ->route('citizen.profile')
            ->with('error', 'Please complete your profile before applying for a service.');
    }
}
