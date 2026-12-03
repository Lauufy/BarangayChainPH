<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CitizenProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ResidentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $term = trim($filters['search'] ?? '');

        $residents = CitizenProfile::query()
            ->with(['user', 'latestIdentityVerification'])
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

        return view('admin.residents.index', compact('residents', 'term'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'barangay' => ['required', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:254'],
        ]);

        $normalizedName = mb_strtolower(trim($data['full_name']));
        $normalizedBarangay = mb_strtolower(trim($data['barangay']));

        DB::transaction(function () use ($request, $data, $normalizedName, $normalizedBarangay): void {
            // Serialize same-key registrations on PostgreSQL so simultaneous staff submissions cannot bypass the check.
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    $normalizedName.'|'.$data['date_of_birth'].'|'.$normalizedBarangay,
                ]);
            }

            $duplicate = CitizenProfile::query()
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

            CitizenProfile::create([
                ...$data,
                'registered_by' => $request->user()->id,
            ]);
        });

        return redirect()->route('admin.residents.index')->with('success', 'Resident registered successfully.');
    }

    public function show(CitizenProfile $resident): View
    {
        $resident->load(['user', 'latestIdentityVerification.reviewer']);
        $applications = $resident->serviceRequests()->latest()->paginate(10, ['*'], 'applications_page');

        return view('admin.residents.show', compact('resident', 'applications'));
    }

    public function update(Request $request, CitizenProfile $resident): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'barangay' => ['required', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:254'],
        ]);

        $normalizedName = mb_strtolower(trim($data['full_name']));
        $normalizedBarangay = mb_strtolower(trim($data['barangay']));
        DB::transaction(function () use ($data, $resident, $normalizedName, $normalizedBarangay): void {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    $normalizedName.'|'.$data['date_of_birth'].'|'.$normalizedBarangay,
                ]);
            }

            $duplicate = CitizenProfile::query()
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

            $resident->update($data);
        });

        return redirect()->route('admin.residents.show', $resident)->with('success', 'Resident profile updated successfully.');
    }
}
