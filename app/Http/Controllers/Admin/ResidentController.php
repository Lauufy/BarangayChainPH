<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreResidentIdCaptureRequest;
use App\Models\CitizenProfile;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SupabaseStorage;
use App\Support\AdminTableQuery;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ResidentController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $dateFilters = AdminTableQuery::filters($request);
        $term = trim($filters['search'] ?? '');
        $walkIn = $request->boolean('walk_in');

        if (! $walkIn && ! $request->boolean('registry') && $term === '' && $dateFilters === [] && ! $request->filled('view_resident') && $request->user()->hasPermission('users.view')) {
            return redirect()->route('admin.users.index', ['users_tab' => 'citizens']);
        }

        $residentQuery = CitizenProfile::query()
            ->activeInRegistry()
            ->with(['user.latestIdentityVerification', 'latestIdentityVerification'])
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.mb_strtolower($term).'%';
                $query->where(function ($query) use ($like): void {
                    $query->whereRaw('LOWER(resident_number) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(full_name) LIKE ?', [$like])
                        ->orWhereHas('user', fn ($users) => $users->whereRaw('LOWER(name) LIKE ?', [$like]));
                });
            });
        AdminTableQuery::dates($residentQuery, $dateFilters, 'created_at');
        $residents = AdminTableQuery::order($residentQuery, $dateFilters, 'created_at')
            ->paginate(15)
            ->setPath(route('admin.residents.index'))
            ->appends($request->except('take_photo', 'issue_on_verification', 'view_resident', 'edit_resident', 'return_to_walk_in', 'applications_page'));

        $rows = $residents->getCollection()->map(fn (CitizenProfile $resident): object => (object) [
            'kind' => 'resident',
            'id' => $resident->resident_number,
            'secondary_id' => null,
            'name' => $resident->full_name ?: $resident->user?->name ?: 'Resident',
            'email' => $resident->contact_email ?: $resident->user?->email,
            'phone' => $resident->contact_phone ?: $resident->user?->phone,
            'role' => 'Citizen',
            'account_status' => null,
            'identity_status' => $resident->identityStatus(),
            'avatar' => null,
            'created_at' => $resident->created_at,
            'account' => null,
            'resident' => $resident,
        ]);
        $residents->setCollection($rows);
        $paginator = $residents;
        $directoryTabs = ['citizens' => ['label' => 'Citizen', 'count' => $residents->total()]];
        $userRecords = collect();
        $statuses = UserController::STATUSES;
        $statusVariants = ['active' => 'success', 'inactive' => 'neutral', 'suspended' => 'danger'];
        $photoResidentId = $request->integer('take_photo') ?: $request->session()->get('resident_photo_id');
        $photoResident = $photoResidentId && $request->user()->hasPermission('residents.verify-in-person')
            ? CitizenProfile::query()->activeInRegistry()->with('latestIdentityVerification.reviewer')->find($photoResidentId)
            : null;
        $editResident = CitizenProfile::focusedDirectoryRecord($request, 'edit_resident', 'residents.update');
        $viewResident = CitizenProfile::focusedDirectoryRecord($request, 'view_resident', 'residents.view');
        $applications = $viewResident?->serviceRequests()->latest()->paginate(10, ['*'], 'applications_page')->withQueryString();

        return view('admin.residents.index', compact(
            'residents', 'term', 'walkIn', 'rows', 'paginator', 'directoryTabs', 'userRecords', 'statuses', 'statusVariants', 'photoResident', 'editResident', 'viewResident', 'applications'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['contact_phone' => Phone::forValidation($request->input('contact_phone'))]);
        $fromUserModule = $request->boolean('user_module_return');
        $requiredForModule = $fromUserModule ? 'required' : 'nullable';
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01', 'before_or_equal:2010-12-31'],
            'barangay' => ['required', 'string', 'max:120'],
            'contact_phone' => ['nullable', Phone::rule()],
            'contact_email' => ['nullable', 'email', 'max:254'],
            'gender' => [$requiredForModule, 'string', Rule::in(array_keys(CitizenProfile::GENDER_OPTIONS))],
            'civil_status' => [$requiredForModule, 'string', Rule::in(['Single', 'Married', 'Widowed', 'Separated', 'Divorced'])],
            'nationality' => [$requiredForModule, 'string', 'max:100'],
            'place_of_birth' => [$requiredForModule, 'string', 'max:255'],
            'city_municipality' => [$requiredForModule, 'string', 'max:255'],
            'province' => [$requiredForModule, 'string', 'max:255'],
            'zip_code' => [$requiredForModule, 'string', 'max:10'],
            'religion' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'house_number' => ['nullable', 'string', 'max:50'],
            'street' => ['nullable', 'string', 'max:255'],
        ]);

        $data['address'] = implode(', ', array_filter([
            $data['house_number'] ?? null,
            $data['street'] ?? null,
            $data['barangay'],
            $data['city_municipality'] ?? null,
            $data['province'] ?? null,
            $data['zip_code'] ?? null,
        ]));

        $resident = DB::transaction(fn (): CitizenProfile => $this->createResidentProfile($request, $data));

        if ($request->boolean('walk_in_return') && $request->user()->hasPermission('permits.walk-in')) {
            return redirect()->route('admin.permits.walk-in.manual')
                ->with('success', 'Resident registered. Choose a service to start a separate walk-in application.');
        }

        if ($request->user()->hasPermission('residents.verify-in-person')) {
            $parameters = ['take_photo' => $resident->id];
            if ($request->user()->hasPermission('residents.issue-sign-in')) {
                $parameters['issue_on_verification'] = $resident->registrationIssuanceToken($request->user());
            }

            $directory = $request->user()->hasPermission('users.view')
                ? redirect()->route('admin.users.index', ['users_tab' => 'citizens'] + $parameters)
                : redirect()->route('admin.residents.index', $parameters);

            return $directory->with('success', 'Resident registered successfully.');
        }

        return redirect()->route('admin.residents.index')->with('success', 'Resident registered successfully.');
    }

    public function createWithId(): View
    {
        return view('admin.residents.register-with-id', [
            'documentTypes' => config('identity_documents'),
        ]);
    }

    public function storeWithId(StoreResidentIdCaptureRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $profileData = Arr::only($data, [
            'full_name',
            'date_of_birth',
            'barangay',
            'contact_phone',
            'contact_email',
            'gender',
            'civil_status',
            'nationality',
            'religion',
            'occupation',
            'house_number',
            'street',
            'place_of_birth',
            'city_municipality',
            'province',
            'zip_code',
        ]);
        $profileData['address'] = implode(', ', array_filter([
            $profileData['house_number'] ?? null,
            $profileData['street'] ?? null,
            $profileData['barangay'],
            $profileData['city_municipality'] ?? null,
            $profileData['province'] ?? null,
            $profileData['zip_code'] ?? null,
        ]));

        $resident = DB::transaction(function () use ($request, $profileData): CitizenProfile {
            $resident = $this->createResidentProfile($request, $profileData);
            $now = now();
            $verification = $resident->identityVerifications()->make([
                'user_id' => null,
                'status' => IdentityVerification::VERIFIED,
                'verification_method' => IdentityVerification::IN_PERSON,
                'document_type' => null,
                'document_path' => null,
                'document_back_key' => null,
                'selfie_path' => null,
                'selfie_source' => null,
                'consented_at' => $now,
                'submitted_at' => $now,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => $now,
            ]);
            $verification->forceFill([
                'approved_identity' => [
                    'name' => trim($profileData['full_name']),
                    'date_of_birth' => $profileData['date_of_birth'],
                ],
            ])->save();

            return $resident;
        });

        return redirect()->route('admin.residents.index', ['view_resident' => $resident->id])
            ->with('success', 'Resident profile created and ID verified in person. Captured ID images were not retained.');
    }

    private function createResidentProfile(Request $request, array $data): CitizenProfile
    {
        $normalizedName = mb_strtolower(trim($data['full_name']));
        $normalizedBarangay = mb_strtolower(trim($data['barangay']));

        if (DB::getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [
                $normalizedName.'|'.$data['date_of_birth'].'|'.$normalizedBarangay,
            ]);
        }

        $duplicate = CitizenProfile::query()
            ->activeInRegistry()
            ->whereDate('date_of_birth', $data['date_of_birth'])
            ->whereRaw('LOWER(TRIM(barangay)) = ?', [$normalizedBarangay])
            ->where(function ($query) use ($normalizedName): void {
                $query->whereRaw('LOWER(TRIM(full_name)) = ?', [$normalizedName])
                    ->orWhereHas('user', fn ($users) => $users->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName]));
            })
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'full_name' => 'A resident with the same name, birth date, and barangay already exists. Review that profile before registering another.',
            ]);
        }

        return CitizenProfile::create([
            ...$data,
            'registered_by' => $request->user()->id,
        ]);
    }

    public function verifyInPerson(Request $request, CitizenProfile $resident, SupabaseStorage $storage, AuditLogger $audit): Response|RedirectResponse
    {
        abort_unless($resident->canVerifyInPerson(), 404);

        $staff = $request->user();
        [$destination, $parameters] = match ($request->input('return_page')) {
            'users' => $staff->hasPermission('users.view')
                ? ['admin.users.index', ['users_tab' => 'citizens']]
                : ['admin.residents.index', []],
            'registry' => ['admin.residents.index', []],
            default => $staff->hasPermission('users.view')
                ? ['admin.users.index', ['users_tab' => 'citizens']]
                : ['admin.residents.index', []],
        };
        $issuanceToken = $request->input('issue_on_verification');
        $autoIssue = in_array($request->input('return_page'), ['users', 'registry'], true)
            && $resident->acceptsRegistrationIssuance($staff, $issuanceToken);
        $return = redirect()->route($destination, $parameters);
        $retry = $autoIssue ? redirect()->route($destination, $parameters + [
            'take_photo' => $resident->id,
            'issue_on_verification' => $issuanceToken,
        ]) : $return;

        $validator = validator($request->all(), [
            'original_id_checked' => ['accepted'],
            'name_and_birth_date_confirmed' => ['accepted'],
            'photo_consent' => ['accepted'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'verification_version' => ['required', 'string', 'size:64'],
        ], [
            'original_id_checked.accepted' => 'Confirm that you inspected the original ID.',
            'name_and_birth_date_confirmed.accepted' => 'Confirm that the name and date of birth match the original ID.',
            'photo_consent.accepted' => 'Confirm that the resident consented to the photo.',
            'photo.required' => 'Take a resident photo before submitting.',
            'photo.mimes' => 'The photo must be a JPG or PNG.',
            'photo.max' => 'The photo must be 5 MB or smaller.',
        ]);
        if ($validator->fails()) {
            return $retry->with('resident_photo_id', $resident->id)->withErrors($validator, 'residentPhoto')
                ->withInput($request->only('original_id_checked', 'name_and_birth_date_confirmed', 'photo_consent'));
        }

        $version = $validator->validated()['verification_version'];
        $staleMessage = 'The resident details or latest verification changed. Review them before taking another photo.';
        if (! hash_equals($resident->inPersonVerificationVersion(), $version)) {
            return $retry->with('resident_photo_id', $resident->id)
                ->withErrors(['verification_version' => $staleMessage], 'residentPhoto');
        }

        $path = null;
        try {
            // Some installations also enforce the existing channel and evidence constraints.
            $hasChannelFields = Schema::hasColumns('identity_verifications', ['channel', 'observed_identity']);
            $path = $storage->upload($request->file('photo'), 'identity-selfies/residents/'.$resident->id);
            $issued = DB::transaction(function () use ($resident, $staff, $audit, $version, $path, $staleMessage, $hasChannelFields, $autoIssue, $issuanceToken): ?array {
                $locked = CitizenProfile::query()->lockForUpdate()->findOrFail($resident->id);
                if (! $locked->canVerifyInPerson() || ! hash_equals($locked->inPersonVerificationVersion(), $version)
                    || ($autoIssue && ! $locked->acceptsRegistrationIssuance($staff, $issuanceToken))) {
                    throw ValidationException::withMessages(['verification_version' => $staleMessage]);
                }

                $checkedAt = now();
                $verification = $locked->identityVerifications()->make([
                    'verification_method' => IdentityVerification::IN_PERSON,
                    'status' => IdentityVerification::VERIFIED,
                    'selfie_path' => $path,
                    'selfie_source' => 'camera',
                    'consented_at' => $checkedAt,
                    'submitted_at' => $checkedAt,
                    'reviewed_by' => $staff->id,
                    'reviewed_at' => $checkedAt,
                ]);
                $verification->approved_identity = [
                    'name' => $locked->full_name,
                    'date_of_birth' => $locked->date_of_birth->toDateString(),
                ];
                if ($hasChannelFields) {
                    $verification->channel = IdentityVerification::IN_PERSON;
                    $verification->observed_identity = $verification->approved_identity;
                }
                $verification->save();

                if (! $autoIssue) {
                    return null;
                }

                $locked->setRelation('latestIdentityVerification', $verification);

                return [$locked, $this->issueCredentials($locked, $staff, $audit, $locked->inPersonVerificationVersion())];
            });
        } catch (ValidationException $exception) {
            $storage->delete($path);

            return $retry->with('resident_photo_id', $resident->id)
                ->withErrors($exception->errors(), 'residentPhoto');
        } catch (Throwable $exception) {
            report($exception);
            if ($path !== null) {
                // A failed commit response can leave a saved row. Confirm before deleting its photo.
                try {
                    if (! IdentityVerification::query()->where('citizen_profile_id', $resident->id)->where('selfie_path', $path)->exists()) {
                        $storage->delete($path);
                    }
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            return $retry->with('resident_photo_id', $resident->id)
                ->withErrors(['photo' => 'The verification could not be confirmed. Check the resident status and try again if needed.'], 'residentPhoto')
                ->withInput($request->only('original_id_checked', 'name_and_birth_date_confirmed', 'photo_consent'));
        }

        return $issued ? $this->signInReceipt($request, ...$issued) : $return->with('success', 'Resident verified successfully.');
    }

    public function issueSignInDetails(Request $request, CitizenProfile $resident, AuditLogger $audit): Response|RedirectResponse
    {
        abort_if($resident->superseded_by_profile_id !== null, 404);
        $return = redirect()->to($resident->directoryUrl($request->user()));
        $version = $request->input('verification_version');

        try {
            [$issuedResident, $temporaryPassword] = DB::transaction(function () use ($resident, $request, $audit, $version): array {
                $locked = CitizenProfile::query()->activeInRegistry()->lockForUpdate()->findOrFail($resident->id);

                return [$locked, $this->issueCredentials($locked, $request->user(), $audit, $version)];
            });
        } catch (ValidationException $exception) {
            return $return->with('error', $exception->validator->errors()->first('issuance'));
        } catch (Throwable $exception) {
            report($exception);

            return $return->with('error', 'Issuance could not be confirmed. Check the resident status before trying again.');
        }

        return $this->signInReceipt($request, $issuedResident, $temporaryPassword);
    }

    private function issueCredentials(CitizenProfile $locked, User $staff, AuditLogger $audit, mixed $version): string
    {
        if ($locked->user_id !== null) {
            throw ValidationException::withMessages(['issuance' => 'This resident already has a linked account.']);
        }
        if (! $locked->canIssueSignInDetails()) {
            throw ValidationException::withMessages(['issuance' => 'Sign-in details require a current in-person verification for this resident.']);
        }
        if (! is_string($version) || ! hash_equals($locked->inPersonVerificationVersion(), $version)) {
            throw ValidationException::withMessages(['issuance' => 'The resident details or verification changed. Review the profile before issuing sign-in details.']);
        }

        $temporaryPassword = Str::password(16);
        $account = new User([
            'name' => $locked->full_name,
            'role' => 'citizen',
            'status' => 'active',
            'password' => $temporaryPassword,
        ]);
        $account->forceFill([
            'barangay_credentials_issued_at' => now('UTC'),
            'resident_password_setup_required' => true,
        ])->save();
        CitizenProfile::withoutTimestamps(fn () => $locked->forceFill(['user_id' => $account->id])->save());
        $audit->log('resident.sign_in_details_issued', $locked, newValues: [
            'account_id' => $account->id,
            'verification_id' => $locked->latestIdentityVerification->id,
        ], actor: $staff);

        return $temporaryPassword;
    }

    private function signInReceipt(Request $request, CitizenProfile $resident, string $temporaryPassword): Response
    {
        if ($request->user()->hasPermission('users.view')) {
            $directory = app(UserController::class)->index($request->duplicate(['users_tab' => 'citizens', 'full' => 1], []));
            $directoryUrl = route('admin.users.index', ['users_tab' => 'citizens'], absolute: false);
        } else {
            $directory = $this->index($request->duplicate([], []));
            $directoryUrl = route('admin.residents.index', absolute: false);
        }

        return response($directory->with(compact('resident', 'temporaryPassword', 'directoryUrl')));
    }

    public function update(Request $request, CitizenProfile $resident): RedirectResponse
    {
        abort_if($resident->superseded_by_profile_id !== null, 404);
        $request->merge(['edit_resident_id' => $resident->id]);
        if ($request->has('contact_phone')) {
            $request->merge(['contact_phone' => Phone::forValidation($request->input('contact_phone'), $resident->contact_phone)]);
        }
        $data = $request->validateWithBag('editResident', [
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'date_of_birth' => ['sometimes', 'required', 'date', 'before:today', 'after:1900-01-01', 'before_or_equal:2010-12-31'],
            'barangay' => ['sometimes', 'required', 'string', 'max:120'],
            'gender' => ['sometimes', 'required', Rule::in(array_keys(CitizenProfile::GENDER_OPTIONS))],
            'civil_status' => ['sometimes', 'required', 'in:Single,Married,Widowed,Separated,Divorced'],
            'nationality' => ['sometimes', 'required', 'string', 'max:100'],
            'place_of_birth' => ['sometimes', 'required', 'string', 'max:255'],
            'city_municipality' => ['sometimes', 'required', 'string', 'max:255'],
            'province' => ['sometimes', 'required', 'string', 'max:255'],
            'zip_code' => ['sometimes', 'required', 'string', 'max:10'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:100'],
            'occupation' => ['sometimes', 'nullable', 'string', 'max:255'],
            'house_number' => ['sometimes', 'nullable', 'string', 'max:50'],
            'street' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact_phone' => ['sometimes', 'nullable', Phone::rule($resident->contact_phone)],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:254'],
        ]);

        if (array_intersect(['house_number', 'street', 'barangay', 'city_municipality', 'province', 'zip_code'], array_keys($data))) {
            $address = [
                'house_number' => $resident->house_number,
                'street' => $resident->street,
                'barangay' => $resident->barangay,
                'city_municipality' => $resident->city_municipality,
                'province' => $resident->province,
                'zip_code' => $resident->zip_code,
            ];
            $data['address'] = implode(', ', array_filter(array_replace($address, array_intersect_key($data, $address))));
        }

        $normalizedName = mb_strtolower(trim($data['full_name']));
        $normalizedBarangay = mb_strtolower(trim($data['barangay']));
        DB::transaction(function () use ($data, $resident, $normalizedName, $normalizedBarangay): void {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    $normalizedName.'|'.$data['date_of_birth'].'|'.$normalizedBarangay,
                ]);
            }

            $duplicate = CitizenProfile::query()
                ->activeInRegistry()
                ->where('id', '<>', $resident->getKey())
                ->whereDate('date_of_birth', $data['date_of_birth'])
                ->whereRaw('LOWER(TRIM(barangay)) = ?', [$normalizedBarangay])
                ->where(function ($query) use ($normalizedName): void {
                    $query->whereRaw('LOWER(TRIM(full_name)) = ?', [$normalizedName])
                        ->orWhereHas('user', fn ($users) => $users->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName]));
                })
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'full_name' => 'Another resident profile already matches this name, birth date, and barangay.',
                ])->errorBag('editResident');
            }

            $lockedResident = CitizenProfile::query()->activeInRegistry()->lockForUpdate()->findOrFail($resident->id);
            $lockedResident->update($data);
        });

        if ($request->boolean('inline_resident_edit')) {
            return back()->with('success', 'Resident profile updated successfully.');
        }

        $backToWalkIn = $request->boolean('return_to_walk_in') && $request->user()->hasPermission('permits.walk-in')
            && $resident->fresh()->hasCompleteDetails();
        $destination = $backToWalkIn ? route('admin.permits.walk-in.manual') : $resident->directoryUrl($request->user(), [
            'edit_resident' => $request->boolean('return_to_walk_in') ? $resident->id : null,
            'return_to_walk_in' => $request->boolean('return_to_walk_in') ? 1 : null,
        ]);

        return redirect()->to($destination)->with('success', 'Resident profile updated successfully.');
    }
}
