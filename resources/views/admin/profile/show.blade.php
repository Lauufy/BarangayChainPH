@extends('layouts.admin')

@section('title', 'Account & Identity')

@section('content')
    @php
        // Shared look (theme tokens follow the light / dark toggle)
        $card = 'rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--gray-800)';
        $line = 'border-(--gray-100) dark:border-(--gray-700)';
        $title = 'text-(--gray-900) dark:text-(--gray-50)';
        $muted = 'text-(--gray-500) dark:text-(--gray-400)';
        $legend = "$line $title w-full border-b pb-2 text-lg font-semibold";

        // Account fields are locked until Edit; employment fields also need an employee record.
        $locked = !$editing;
        $employmentLocked = !$editing || !$profile;

        // After a failed save the old input is used instead of the stored values.
        $hasOld = old('_form') === 'details';
        $stored = fn(string $field) => $hasOld ? null : $profile?->{$field};

        // Select options
        $employmentTypes = [
            'full_time' => 'Full-time',
            'part_time' => 'Part-time',
            'contract' => 'Contract',
        ];

        $departments = [
            'administration_records' => 'Administration & Records',
            'barangay_council' => 'Barangay Council',
            'finance_treasury' => 'Finance & Treasury',
            'peace_order' => 'Peace & Order',
            'health_nutrition' => 'Health & Nutrition',
            'social_welfare' => 'Social Welfare',
            'disaster_risk_reduction' => 'Disaster Risk Reduction',
            'environment_infrastructure' => 'Environment & Infrastructure',
            'others' => 'Others',
        ];

        $positions = [
            'punong_barangay' => 'Punong Barangay',
            'barangay_kagawad' => 'Barangay Kagawad',
            'sk_chairperson' => 'SK Chairperson',
            'sk_kagawad' => 'SK Kagawad',
            'barangay_secretary' => 'Barangay Secretary',
            'barangay_treasurer' => 'Barangay Treasurer',
            'barangay_tanod' => 'Barangay Tanod',
            'administrative_assistant' => 'Administrative Assistant',
            'bhw' => 'Barangay Health Worker (BHW)',
            'day_care_worker' => 'Day Care Worker',
            'others' => 'Others',
        ];

        $offices = [
            'office_punong_barangay' => 'Office of the Punong Barangay',
            'secretarys_office' => "Barangay Secretary's Office",
            'treasurers_office' => "Barangay Treasurer's Office",
            'administrative_office' => 'Barangay Administrative Office',
            'council_office' => 'Barangay Council Office',
            'peace_order_office' => 'Barangay Peace & Order Office',
            'health_station' => 'Barangay Health Station',
            'social_welfare_desk' => 'Social Welfare Desk',
            'disaster_response_office' => 'Disaster Response Office',
            'environment_sanitation_office' => 'Environment & Sanitation Office',
            'others' => 'Others',
        ];
    @endphp

    <div class="admin-module mx-auto max-w-4xl space-y-5">

        {{-- Only errors that belong on the profile page (not modal or separate-form errors) --}}
        @if ($pageErrors->isNotEmpty())
            <div role="alert"
                class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($pageErrors as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-profile.hero :user="$user" :photo-path="$profile?->photo_path"
            :photo-url="route('admin.profile.photo.show')" :photo-action="route('admin.profile.photo')"
            photo-input-id="admin-profile-photo" photo-label-id="photo-label" :auto-upload="false"
            :photo-version="$user->updated_at?->timestamp" :photo-enabled="true" :edit-enabled="true"
            :editing="$editing" edit-button-id="edit-trigger" />

        {{-- Account + employment details (editable fields unlock when Edit is clicked) --}}
        <form id="profile-form" method="POST" action="{{ route('admin.profile.update') }}"
            class="{{ $card }} space-y-6 p-4 sm:p-6" data-validate data-has-profile="{{ $profile ? '1' : '0' }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="_form" value="details">

            <fieldset>
                <legend class="{{ $legend }}">Account Information</legend>

                {{-- Always locked --}}
                <div class="mt-4 grid gap-4 sm:grid-cols-3">
                    <x-form.input light placeholder=" " name="role" label="Role"
                        :value="ucfirst($user->role)" :use-old="false" disabled />

                    <x-form.input light placeholder=" " name="account_status" label="Account status"
                        :value="$user->status ? ucfirst($user->status) : 'Not added'" :use-old="false" disabled />

                    <x-form.input light placeholder=" " name="member_since" label="Member since"
                        :value="$user->created_at?->format('M j, Y') ?: 'Not added'" :use-old="false" disabled />
                </div>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-form.input light placeholder=" " name="name" label="Full name" :value="$user->name" required
                        maxlength="255" autocomplete="name" data-editable :disabled="$locked" />

                    <x-form.input light placeholder=" " name="phone" label="Phone number" type="tel"
                        :value="$user->phone" maxlength="20" autocomplete="tel" data-editable :disabled="$locked" />

                    <div class="sm:col-span-2">
                        <x-form.input light placeholder=" " name="email" label="Email address" type="email"
                            :value="$user->email" required maxlength="255" autocomplete="email" data-editable
                            :disabled="$locked" />
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend class="{{ $legend }}">Employment Details</legend>

                <p class="{{ $muted }} mt-3 text-sm">
                    @if ($profile)
                        Your Employee ID comes from your employee record and cannot be changed. The rest can be updated
                        with Edit.
                    @else
                        No employee record was found for this account, so these details cannot be edited here.
                    @endif
                </p>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    {{-- Employee ID: always read-only --}}
                    <x-form.input light placeholder=" " name="employee_id" label="Employee ID"
                        :value="$profile?->employee_id ?: 'Not added'" :use-old="false" readonly />

                    <x-form.input light name="employment_type" label="Employment type" type="select" required
                        :options="$employmentTypes" :value="$profile?->employment_type" data-editable data-employment
                        :disabled="$employmentLocked" />

                    <x-form.input light name="department" label="Department" type="select" required
                        :options="$departments" :value="$profile?->department" data-pick="department"
                        data-stored="{{ $stored('department') }}" data-editable data-employment
                        :disabled="$employmentLocked" />

                    <div data-other-for="department" class="hidden">
                        <x-form.input light name="department_other" label="Specify Department"
                            placeholder="Enter department" maxlength="255" data-editable data-employment
                            :disabled="$employmentLocked" />
                    </div>

                    <x-form.input light name="position" label="Position" type="select" required
                        :options="$positions" :value="$profile?->position" data-pick="position"
                        data-stored="{{ $stored('position') }}" data-editable data-employment
                        :disabled="$employmentLocked" />

                    <div data-other-for="position" class="hidden">
                        <x-form.input light name="position_other" label="Specify Position"
                            placeholder="Enter position" maxlength="255" data-editable data-employment
                            :disabled="$employmentLocked" />
                    </div>

                    <x-form.input light name="office" label="Office (Optional)" type="select"
                        :options="$offices" :value="$profile?->office" data-pick="office"
                        data-stored="{{ $stored('office') }}" data-editable data-employment
                        :disabled="$employmentLocked" />

                    <div data-other-for="office" class="hidden">
                        <x-form.input light name="office_other" label="Specify Office" placeholder="Enter office"
                            maxlength="255" data-editable data-employment :disabled="$employmentLocked" />
                    </div>

                    <x-form.input light raised type="date" name="date_hired" label="Date Hired (Optional)"
                        max="{{ now()->toDateString() }}" :value="$profile?->date_hired?->toDateString()" data-editable
                        data-employment :disabled="$employmentLocked" />
                </div>
            </fieldset>

            <div id="edit-actions" @class(['border-t pt-5 flex gap-3', $line, 'hidden' => !$editing])>
                <x-form.button type="button" id="cancel-button" color="slate" class="w-full py-2.5!">
                    Cancel
                </x-form.button>
                <x-form.button type="submit" color="#17325c" loading-text="Saving..." class="w-full py-2.5!">
                    Save
                </x-form.button>
            </div>
        </form>

        <x-profile.security :password-action="route('admin.profile.update')"
            :two-factor-action="route('admin.profile.two-factor')" :two-factor-enabled="$user->two_factor_enabled"
            :password-modal-open="old('_form') === 'password' && $errors->any()"
            :two-factor-modal-open="old('_form') === 'two_factor' && $errors->any()" />
    </div>

    <script>
        (() => {
            const form = document.getElementById('profile-form');
            const editTrigger = document.getElementById('edit-trigger');
            const actions = document.getElementById('edit-actions');
            const cancelButton = document.getElementById('cancel-button');

            // ---- "Specify ..." box: shown only while "Others" is selected ----
            form.querySelectorAll('[data-pick]').forEach((select) => {
                const box = form.querySelector(`[data-other-for="${select.dataset.pick}"]`);
                const input = box.querySelector('input');

                const refresh = () => {
                    const show = select.value === 'others';
                    box.classList.toggle('hidden', !show);
                    input.required = show;
                };

                select.addEventListener('change', refresh);

                // A saved value that is not in the list was typed under "Others".
                const saved = select.dataset.stored;
                if (saved && ![...select.options].some((option) => option.value === saved)) {
                    select.value = 'others';
                    input.value = saved;
                }

                refresh();
            });

            // ---- Edit mode: fields stay locked until Edit is clicked ----
            if (editTrigger && actions && cancelButton) {
                const hasProfile = form.dataset.hasProfile === '1';
                const fields = form.querySelectorAll('[data-editable]');

                editTrigger.addEventListener('click', () => {
                    fields.forEach((field) => {
                        // Employment fields need an employee record.
                        if (field.hasAttribute('data-employment') && !hasProfile) return;
                        field.disabled = false;
                    });
                    editTrigger.classList.add('hidden');
                    actions.classList.remove('hidden');
                    fields[0]?.focus();
                });

                // Reload to discard unsaved changes.
                cancelButton.addEventListener('click', () => window.location.reload());
            }

            // ---- Photo upload: check size first, then submit ----
            const photoInput = document.getElementById('admin-profile-photo');
            const photoError = document.getElementById('photo-error');
            const photoLabel = document.getElementById('photo-label');
            const maxPhotoBytes = 2 * 1024 * 1024;

            photoInput?.addEventListener('change', () => {
                const file = photoInput.files[0];
                if (!file) return;

                if (file.size > maxPhotoBytes) {
                    photoError.textContent = 'The photo must not be larger than 2 MB.';
                    photoError.classList.remove('hidden');
                    photoInput.value = '';
                    return;
                }

                photoError.classList.add('hidden');
                photoLabel.textContent = 'Uploading...';
                photoInput.form.submit();
            });
        })();
    </script>
@endsection