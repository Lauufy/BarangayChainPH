@extends('layouts.citizen')

@section('title', 'Account & Identity')

@section('content')
    @php
        // Shared look (theme tokens follow the light / dark toggle)
        $card =
            'rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--gray-800)';
        $line = 'border-(--gray-100) dark:border-(--gray-700)';
        $title = 'text-(--gray-900) dark:text-(--gray-50)';
        $muted = 'text-(--gray-500) dark:text-(--gray-400)';
        $legend = "$line $title w-full border-b pb-2 text-lg font-semibold";
        $primary = 'bg-[#17325c] text-white hover:bg-[#10244a] dark:bg-(--blue-600) dark:hover:bg-(--blue-700)';
        $outline =
            'border border-(--gray-300) text-(--gray-700) hover:bg-(--gray-50) dark:border-(--gray-600) dark:text-(--gray-200) dark:hover:bg-(--gray-700)';

        // Security and photo validation errors are shown beside their own controls.
        $pageErrors = collect($errors->getMessages())
            ->except(['photo', 'two_factor_enabled', 'current_password', 'password', 'password_confirmation', 'resident_number'])
            ->flatten();

        $civilStatuses = [
            'Single' => 'Single',
            'Married' => 'Married',
            'Widowed' => 'Widowed',
            'Separated' => 'Separated',
            'Divorced' => 'Divorced',
        ];
    @endphp

    <div class="space-y-6">

        @unless ($verified)
            <x-partials.citizen-notice type="amber" title="Profile editing is locked" :button-text="$status === 'pending' ? 'View status' : 'Verify account'" :url="route('citizen.identity-verification')">
                @if ($status === 'pending')
                    Your identity application is being reviewed. Editing opens once it is approved.
                @else
                    Profile editing is available only after your identity verification is approved.
                @endif
            </x-partials.citizen-notice>
        @endunless

        @if ($pageErrors->isNotEmpty())
            <div role="alert"
                class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($pageErrors as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-profile.hero :user="$user" :photo-path="$profile?->photo_path" :photo-url="route('citizen.profile.photo.show')" :photo-action="route('citizen.profile.photo')" :photo-version="$profile?->updated_at?->timestamp"
            :photo-enabled="$verified" :edit-enabled="$verified" :editing="$editing" :verified="$verified" />

        <section class="{{ $card }} space-y-3 p-4 sm:p-6" aria-labelledby="resident-link-heading">
            <h2 id="resident-link-heading" class="{{ $legend }}">Link your barangay resident record</h2>
            @if ($residentLink?->status === 'approved')
                <p>Linked to Resident ID <strong>{{ $profile?->resident_number }}</strong>.</p>
                <p>Find eligible walk-in records in <a class="underline" href="{{ route('citizen.applications') }}">Applications</a>
                    and <a class="underline" href="{{ route('citizen.documents') }}">Documents</a>.</p>
            @elseif ($residentLink?->status === 'pending')
                @if ($verified)
                    <p>Pending staff review. Check this page for a decision.</p>
                @else
                    <p>Pending identity verification.
                        <a class="underline" href="{{ route('citizen.identity-verification') }}">Complete verification or check its status</a>.
                    </p>
                @endif
            @else
                @if ($residentLink?->status === 'rejected')
                    <p class="{{ $title }}"><strong>Link request rejected.</strong>
                        {{ \App\Models\ResidentLinkRequest::REASONS[$residentLink->rejection_reason] ?? 'Contact the barangay office for help.' }}
                    </p>
                @endif
                <p class="{{ $muted }}">Use the Resident ID from your barangay office registration. Staff will review your request after online identity verification.</p>
                <form method="POST" action="{{ route('citizen.profile.resident-link') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <x-form.input light name="resident_number" label="Resident ID" maxlength="40" required autocomplete="off" />
                    <x-form.button type="submit" color="#17325c" hoverColor="#10244a" loading-text="Submitting request...">Request link</x-form.button>
                </form>
            @endif
        </section>

        {{-- Only fields marked data-editable unlock when Edit is clicked --}}
        <form id="profile-form" method="POST" action="{{ route('citizen.profile.update') }}"
            class="{{ $card }} space-y-6 p-4 sm:p-6">
            @csrf
            @method('PUT')
            <input type="hidden" name="_form" value="details">

            <fieldset>
                <legend class="{{ $legend }}">Account Information</legend>

                {{-- Verified details (checked against your ID, so always locked) --}}
                <div class="mt-4">
                    <h3 class="{{ $title }} text-sm font-semibold">Verified details</h3>
                    <p class="{{ $muted }} mt-0.5 text-sm">
                        These are checked against your ID, so they cannot be edited.
                    </p>

                    <div class="mt-4 grid gap-4 sm:grid-cols-3">
                        <x-form.input light placeholder=" " name="date_of_birth" label="Date of birth" :value="$profile?->date_of_birth?->format('M j, Y') ?: 'Not added'"
                            :use-old="false" disabled />

                        <x-form.input light placeholder=" " name="gender" label="Gender" :value="$profile?->gender ?: 'Not added'"
                            :use-old="false" disabled />

                        <x-form.input light placeholder=" " name="place_of_birth" label="Place of birth" :value="$profile?->place_of_birth ?: 'Not added'"
                            :use-old="false" disabled />
                    </div>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    {{-- Name and age are always locked --}}
                    <x-form.input light placeholder=" " name="full_name" label="Full name" :value="$user->name" disabled />
                    <x-form.input light placeholder=" " name="age" label="Age" :value="$profile?->age()" disabled />

                    <x-form.input light name="civil_status" label="Civil status" type="select" placeholder="Select"
                        :options="$civilStatuses" :value="$profile?->civil_status" data-editable :disabled="!$editing" />

                    <x-form.input light placeholder=" " name="religion" label="Religion" :value="$profile?->religion" data-editable
                        :disabled="!$editing" />
                    <x-form.input light placeholder=" " name="occupation" label="Occupation" :value="$profile?->occupation"
                        data-editable :disabled="!$editing" />
                    <x-form.input light placeholder=" " name="nationality" label="Nationality" :value="$profile?->nationality"
                        data-editable :disabled="!$editing" />
                </div>
            </fieldset>

            <fieldset>
                <legend class="{{ $legend }}">Contact and Address</legend>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-form.input light placeholder=" " name="phone" label="Phone number" type="tel"
                        :value="$user->phone" data-editable :disabled="!$editing" />
                    <x-form.input light placeholder=" " name="house_number" label="House number" :value="$profile?->house_number"
                        data-editable :disabled="!$editing" />
                    <x-form.input light placeholder=" " name="barangay" label="Barangay" :value="$profile?->barangay" data-editable
                        :disabled="!$editing" />
                    <x-form.input light placeholder=" " name="city_municipality" label="City / Municipality"
                        :value="$profile?->city_municipality" data-editable :disabled="!$editing" />
                    <x-form.input light placeholder=" " name="province" label="Province" :value="$profile?->province" data-editable
                        :disabled="!$editing" />
                    <x-form.input light placeholder=" " name="zip_code" label="ZIP code" :value="$profile?->zip_code" data-editable
                        :disabled="!$editing" />
                </div>
            </fieldset>

            @if ($verified)
                <div class="{{ $line }} border-t pt-5">
                    <div id="edit-actions" @class(['flex gap-3', 'hidden' => !$editing])>
                        <button type="button" id="cancel-button"
                            class="{{ $outline }} w-full rounded-md px-5 py-2.5 text-sm font-semibold">
                            Cancel
                        </button>
                        <button type="submit"
                            class="{{ $primary }} w-full rounded-md px-5 py-2.5 text-sm font-semibold">
                            Save
                        </button>
                    </div>
                </div>
            @endif
        </form>

        <x-profile.security :password-action="route('citizen.profile.password')" :two-factor-action="route('citizen.profile.two-factor')" :two-factor-enabled="$user->two_factor_enabled" :password-modal-open="old('_form') === 'password' && $errors->any()"
            :two-factor-modal-open="old('_form') === 'two_factor' && $errors->any()" />
    </div>

    @if ($verified)
        <script>
            (() => {
                const form = document.getElementById('profile-form');
                const editButton = document.getElementById('edit-button');
                const actions = document.getElementById('edit-actions');
                const cancelButton = document.getElementById('cancel-button');

                if (!form || !editButton || !actions || !cancelButton) return;

                editButton.addEventListener('click', () => {
                    form.querySelectorAll('[data-editable]').forEach((field) => (field.disabled = false));
                    editButton.classList.add('hidden');
                    actions.classList.remove('hidden');
                });

                // Reload to discard unsaved changes.
                cancelButton.addEventListener('click', () => window.location.reload());
            })();
        </script>
    @endif
@endsection
