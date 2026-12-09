<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CitizenProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ResidentController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $term = trim($filters['search'] ?? '');
        $walkIn = $request->boolean('walk_in');

        if (! $walkIn && $term === '' && $request->user()->hasPermission('users.view')) {
            return redirect()->route('admin.users.index', ['users_tab' => 'citizens']);
        }

        $residents = CitizenProfile::query()
            ->activeInRegistry()
            ->with(['user.latestIdentityVerification', 'latestIdentityVerification'])
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.mb_strtolower($term).'%';
                $query->where(function ($query) use ($like): void {
                    $query->whereRaw('LOWER(resident_number) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(full_name) LIKE ?', [$like])
                        ->orWhereHas('user', fn ($users) => $users->whereRaw('LOWER(name) LIKE ?', [$like]));
                });
            })
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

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

        return view('admin.residents.index', compact(
            'residents', 'term', 'walkIn', 'rows', 'paginator', 'directoryTabs', 'userRecords', 'statuses', 'statusVariants'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $fromUserModule = $request->boolean('user_module_return');
        $requiredForModule = $fromUserModule ? 'required' : 'nullable';
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'barangay' => ['required', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:254'],
            'gender' => [$requiredForModule, 'string', Rule::in(['Male', 'Female'])],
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

        $normalizedName = mb_strtolower(trim($data['full_name']));
        $normalizedBarangay = mb_strtolower(trim($data['barangay']));

        $resident = DB::transaction(function () use ($request, $data, $normalizedName, $normalizedBarangay): CitizenProfile {
            // Serialize same-key registrations on PostgreSQL so simultaneous staff submissions cannot bypass the check.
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
        });

        if ($request->boolean('walk_in_return') && $request->user()->hasPermission('permits.walk-in')) {
            return redirect()->route('admin.permits.walk-in.services', $resident)
                ->with('success', 'Resident registered. Complete any missing profile details before starting the application.');
        }

        return redirect()->route('admin.residents.index')->with('success', 'Resident registered successfully.');
    }

    public function show(CitizenProfile $resident): View
    {
        abort_if($resident->superseded_by_profile_id !== null, 404);
        $resident->load(['user.latestIdentityVerification.reviewer', 'latestIdentityVerification.reviewer']);
        $applications = $resident->serviceRequests()->latest()->paginate(10, ['*'], 'applications_page');

        return view('admin.residents.show', compact('resident', 'applications'));
    }

    public function update(Request $request, CitizenProfile $resident): RedirectResponse
    {
        abort_if($resident->superseded_by_profile_id !== null, 404);
        $data = $request->validate([
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'date_of_birth' => ['sometimes', 'required', 'date', 'before:today', 'after:1900-01-01'],
            'barangay' => ['sometimes', 'required', 'string', 'max:120'],
            'gender' => ['sometimes', 'required', 'in:Male,Female'],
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
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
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
                ]);
            }

            $lockedResident = CitizenProfile::query()->activeInRegistry()->lockForUpdate()->findOrFail($resident->id);
            $lockedResident->update($data);
        });

        return redirect()->route('admin.residents.show', $resident)->with('success', 'Resident profile updated successfully.');
    }
}
