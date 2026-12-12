@extends('layouts.admin')

@section('title', 'Account & Security')

@section('content')
    @php
        // Shared look (theme tokens follow the light / dark toggle)
        $card = 'rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--gray-800)';
        $line = 'border-(--gray-100) dark:border-(--gray-700)';
        $title = 'text-(--gray-900) dark:text-(--gray-50)';
        $muted = 'text-(--gray-500) dark:text-(--gray-400)';
        $legend = "$line $title w-full border-b pb-2 text-lg font-semibold";
        $grid = 'mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3';

        // Account fields are locked until Edit; employment fields also need an employee record.
        $locked = !$editing;
        $employmentLocked = !$editing || !$profile;

        // After a failed save the old input is used instead of the stored values.
        $stored = fn(string $field) => old('_form') === 'details' ? null : $profile?->{$field};

        // Select options
        $employmentTypes = ['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract'];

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

        // field => [label, options, required]; each also has a "Specify" box for Others
        $picks = [
            'department' => ['Department', $departments, true],
            'position' => ['Position', $positions, true],
            'office' => ['Office', $offices, false],
        ];
    @endphp

    <div class="admin-module w-full space-y-5">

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

        {{-- Editable fields unlock when Edit is clicked --}}
        <form id="profile-form" method="POST" action="{{ route('admin.profile.update') }}"
            class="{{ $card }} space-y-6 p-4 sm:p-6" data-validate data-has-profile="{{ $profile ? '1' : '0' }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="_form" value="details">

            <fieldset>
                <legend class="{{ $legend }}">Account Information</legend>

                <div class="{{ $grid }}">
                    {{-- Always locked --}}
                    <x-form.input light placeholder=" " name="role" label="Role"
                        :value="ucfirst($user->role)" :use-old="false" disabled />
                    <x-form.input light placeholder=" " name="account_status" label="Account status"
                        :value="$user->status ? ucfirst($user->status) : 'Not added'" :use-old="false" disabled />
                    <x-form.input light placeholder=" " name="member_since" label="Member since"
                        :value="$user->created_at?->format('M j, Y') ?: 'Not added'" :use-old="false" disabled />

                    <x-form.input light placeholder=" " name="name" label="Full name" :value="$user->name" required
                        maxlength="255" autocomplete="name" data-editable :disabled="$locked" />
                    <x-form.input light name="phone" label="Mobile number" type="tel" prefix="+63"
                        :value="$user->phone" :phone-original="$user->phone" data-editable :disabled="$locked" />
                    <x-form.input light placeholder=" " name="email" label="Email address" type="email"
                        :value="$user->email" required maxlength="255" autocomplete="email" data-editable
                        :disabled="$locked" />
                </div>
            </fieldset>

            <fieldset>
                <legend class="{{ $legend }}">Employment Details</legend>

                <p class="{{ $muted }} mt-3 text-sm">
                    {{ $profile
                        ? 'Your Employee ID comes from your employee record and cannot be changed. The rest can be updated with Edit.'
                        : 'No employee record was found for this account, so these details cannot be edited here.' }}
                </p>

                <div class="{{ $grid }}">
                    <x-form.input light placeholder=" " name="employee_id" label="Employee ID"
                        :value="$profile?->employee_id ?: 'Not added'" :use-old="false" readonly />

                    <x-form.input light name="employment_type" label="Employment type" type="select" required
                        :options="$employmentTypes" :value="$profile?->employment_type" data-editable data-employment
                        :disabled="$employmentLocked" />

                    @foreach ($picks as $field => [$label, $options, $required])
                        <x-form.input light :name="$field" :label="$required ? $label : $label . ' (Optional)'"
                            type="select" :required="$required" :options="$options" :value="$profile?->{$field}"
                            data-pick="{{ $field }}" data-stored="{{ $stored($field) }}" data-editable data-employment
                            :disabled="$employmentLocked" />

                        <div data-other-for="{{ $field }}" class="hidden">
                            <x-form.input light :name="$field . '_other'" :label="'Specify ' . $label"
                                :placeholder="'Enter ' . strtolower($label)" maxlength="255" data-editable
                                data-employment :disabled="$employmentLocked" />
                        </div>
                    @endforeach

                    <x-form.input light raised type="date" name="date_hired" label="Date Hired (Optional)"
                        max="{{ now()->toDateString() }}" :value="$profile?->date_hired?->toDateString()" data-editable
                        :hint="$profile?->hire_year ? 'Recorded hire year: ' . $profile->hire_year : null"
                        data-employment :disabled="$employmentLocked" />
                </div>
            </fieldset>

            <div id="edit-actions" @class(['flex justify-end gap-3 border-t pt-5', $line, 'hidden' => !$editing])>
                <x-form.button type="button" id="cancel-button" color="slate" class="w-full py-2.5! sm:w-[15%]">
                    Cancel
                </x-form.button>
                <x-form.button type="submit" color="#17325c" loading-text="Saving..." class="w-full py-2.5! sm:w-[15%]">
                    Save
                </x-form.button>
            </div>
        </form>

        <x-profile.security :password-action="route('admin.profile.update')"
            :deactivation-action="$user->isStaff() ? route('profile.deactivate') : null"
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

            // "Specify ..." box shows only while "Others" is selected
            form.querySelectorAll('[data-pick]').forEach((select) => {
                const box = form.querySelector(`[data-other-for="${select.dataset.pick}"]`);
                const input = box.querySelector('input');

                const refresh = () => {
                    const show = select.value === 'others';
                    box.classList.toggle('hidden', !show);
                    input.required = show;
                };

                select.addEventListener('change', refresh);

                // A saved value that is not in the list was typed under "Others"
                const saved = select.dataset.stored;
                if (saved && ![...select.options].some((option) => option.value === saved)) {
                    select.value = 'others';
                    input.value = saved;
                }

                refresh();
            });

            // Fields stay locked until Edit is clicked
            if (editTrigger && actions && cancelButton) {
                const hasProfile = form.dataset.hasProfile === '1';
                const fields = form.querySelectorAll('[data-editable]');

                editTrigger.addEventListener('click', () => {
                    fields.forEach((field) => {
                        // Employment fields need an employee record
                        if (field.hasAttribute('data-employment') && !hasProfile) return;
                        field.disabled = false;
                    });
                    editTrigger.classList.add('hidden');
                    actions.classList.remove('hidden');
                    fields[0]?.focus();
                });

                // Reload to discard unsaved changes
                cancelButton.addEventListener('click', () => window.location.reload());
            }

            // Photo upload: check size first, then submit
            const photoInput = document.getElementById('admin-profile-photo');
            const photoError = document.getElementById('photo-error');
            const photoLabel = document.getElementById('photo-label');

            photoInput?.addEventListener('change', () => {
                const file = photoInput.files[0];
                if (!file) return;

                if (file.size > 2 * 1024 * 1024) {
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
