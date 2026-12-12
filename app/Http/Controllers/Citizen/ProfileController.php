<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Concerns\UpdatesTwoFactor;
use App\Http\Controllers\Controller;
use App\Models\CitizenProfile;
use App\Models\User;
use App\Services\SupabaseStorage;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

/** Manages the signed-in citizen's profile and private photo. */
class ProfileController extends Controller
{
    use UpdatesTwoFactor;

    public function __construct(private SupabaseStorage $supabaseStorage) {}

    public function show(Request $request)
    {
        $user = $request->user();
        $verified = $user->isIdentityVerified();
        $errors = $request->session()->get('errors');
        $bag = $errors?->getBag('default');
        $editing = $request->session()->getOldInput('_form') === 'details'
            && $bag?->hasAny([
                'civil_status',
                'religion',
                'occupation',
                'house_number',
                'barangay',
                'city_municipality',
                'province',
                'zip_code',
                'phone',
            ]);

        return view('citizen.profile.show', [
            'user' => $user,
            'profile' => $user->citizenProfile,
            'status' => $user->identityStatus(),
            'verified' => $verified,
            // Stay unlocked when a save failed, so the errors are visible
            'editing' => $verified && (bool) $editing,
        ]);
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required',
                'string',
                'confirmed',
                'max:16',
                Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised(),
            ],
        ]);

        $request->user()->forceFill(['password' => $validated['password']])->save();

        return redirect()->route('citizen.profile')->with('success', 'Your password was changed successfully.');
    }

    public function update(Request $request)
    {
        $profile = $this->verifiedProfile($request);

        $data = $request->validate([
            'civil_status' => 'required|in:Single,Married,Widowed,Separated,Divorced',
            'religion' => 'nullable|max:100',
            'occupation' => 'nullable|max:255',
            'house_number' => 'nullable|max:50',
            'barangay' => 'required|max:255',
            'city_municipality' => 'required|max:255',
            'province' => 'required|max:255',
            'zip_code' => 'required|max:10',
        ]);

        $data['address'] = implode(', ', array_filter([
            $data['house_number'] ?? null,
            $data['barangay'],
            $data['city_municipality'],
            $data['province'],
            $data['zip_code'],
        ]));

        DB::transaction(function () use ($profile, $data, $request): void {
            $this->lockOwnedProfile($profile, $request->user())->update($data);
        });

        return redirect()->route('citizen.profile')->with('success', 'Your profile was updated.');
    }

    public function updateContact(Request $request): RedirectResponse
    {
        $account = $request->user();
        abort_unless($account->hasBarangayCredentials(), 403);
        $profile = $this->verifiedProfile($request);
        if ($request->has('contact_phone')) {
            $request->merge(['contact_phone' => Phone::forValidation($request->input('contact_phone'), $profile->contact_phone)]);
        }

        $data = $request->validate([
            'contact_email' => ['nullable', 'email', 'max:254'],
            'contact_phone' => ['nullable', Phone::rule($profile->contact_phone)],
        ]);

        DB::transaction(fn () => $this->lockOwnedProfile($profile, $account)->update($data));

        return redirect()->route('citizen.profile')->with('success', 'Your contact details were updated.');
    }

    public function photo(Request $request)
    {
        $profile = $this->verifiedProfile($request);

        $request->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png|max:2048',
        ], [
            'photo.max' => 'The photo must not be larger than 2 MB.',
        ]);

        $path = $request->file('photo')->store('profile-photos', 'supabase');
        if (! $path) {
            return back()->withErrors(['photo' => 'Your photo could not be saved. Please try again.']);
        }

        try {
            $oldPath = DB::transaction(function () use ($profile, $path, $request): ?string {
                $lockedProfile = $this->lockOwnedProfile($profile, $request->user());
                $oldPath = $lockedProfile->photo_path;
                $lockedProfile->update(['photo_path' => $path]);

                return $oldPath;
            });
        } catch (\Throwable $exception) {
            Storage::disk('supabase')->delete($path);

            throw $exception;
        }

        // Remove the old photo only after the new one is saved
        if ($oldPath) {
            Storage::disk('supabase')->delete($oldPath);
        }

        return redirect()->route('citizen.profile')->with('success', 'Your photo was updated.');
    }

    public function showPhoto(Request $request): RedirectResponse
    {
        $path = $request->user()->citizenProfile()->value('photo_path');

        abort_unless($path, 404);

        return redirect()->away($this->supabaseStorage->temporaryUrl($path, now()->addMinutes(10)));
    }

    private function verifiedProfile(Request $request): CitizenProfile
    {
        $user = $request->user();

        abort_unless($user->isIdentityVerified() && $user->citizenProfile, 403);

        return $user->citizenProfile;
    }

    private function lockOwnedProfile(CitizenProfile $profile, User $account): CitizenProfile
    {
        User::query()->lockForUpdate()->findOrFail($account->id);
        $owned = $account->citizenProfile()->whereKey($profile->id)->lockForUpdate()->first();
        abort_unless($owned, 409, 'Your resident profile changed. Reload the page and try again.');

        return $owned;
    }
}
