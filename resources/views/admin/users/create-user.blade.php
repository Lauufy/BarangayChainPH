{{-- Create account popup. Opened by the "Add New" button in index.blade.php. --}}
@php
    $residentSelected =
        $createAsResident ||
        ($createFailed && old('role') === 'citizen') ||
        (!$createFailed && !auth()->user()->hasPermission('users.add'));
@endphp
<form action="{{ $residentSelected ? route('admin.residents.store') : route('admin.users.store') }}"
    data-account-action="{{ route('admin.users.store') }}" data-resident-action="{{ route('admin.residents.store') }}"
    method="POST" class="contents" data-validate>
    @csrf

    <x-admin.modal id="createUserModal" title="Create account or resident record"
        subtitle="Staff and admin receive sign-in accounts. Citizens register their own accounts; use Citizen here to register a resident profile."
        size="max-w-3xl" :open="$createFailed || $createAsResident" :close-on-backdrop="false">


        <div class="space-y-6 p-6">
            <x-feedbacks.form-errors />

            {{-- Account --}}
            <fieldset class="border-(--gray-200) border-t pt-5 dark:border-white/10">
                <legend class="text-(--blue-700) dark:text-(--celadon-500) text-xs font-bold uppercase tracking-wide">
                    Account
                </legend>

                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <x-form.input light :use-old="false" id="createUserName" :name="$residentSelected ? 'full_name' : 'name'" label="Full Name"
                        required autofocus autocomplete="name" placeholder="Enter full name" data-validate
                        :value="$createFailed ? old('full_name', old('name')) : ''" />

                    <div id="createUserEmailField" data-account-email @class(['hidden' => $residentSelected])>
                        <x-form.input light :use-old="$createFailed" name="email" label="Email Address" type="email"
                            :required="!$residentSelected" :disabled="$residentSelected" autocomplete="email" placeholder="Enter email address"
                            data-validate />
                    </div>

                    <x-form.input light :use-old="false" id="createUserRole" name="role" label="Role / Record Type"
                        type="select" :options="[
                            ...auth()->user()->hasPermission('users.add') ? ['staff' => 'Staff / Employee'] : [],
                            ...auth()->user()->isAdmin() ? ['admin' => 'Administrator'] : [],
                            ...auth()->user()->hasPermission('residents.add') ? ['citizen' => 'Citizen'] : [],
                        ]" :value="$createFailed
                            ? old('role', $residentSelected ? 'citizen' : 'staff')
                            : ($residentSelected
                                ? 'citizen'
                                : 'staff')" required />

                    <x-form.input light :use-old="false" id="createUserPhone" :name="$residentSelected ? 'contact_phone' : 'phone'"
                        label="Mobile number (optional)" type="tel" prefix="+63"
                        :value="$createFailed ? old('contact_phone', old('phone')) : ''" />
                </div>
            </fieldset>

            {{-- Accountless resident profile (Citizen selection) --}}
            <fieldset id="createUserCitizenProfile" @class([
                'hidden' => !$residentSelected,
                'border-(--gray-200) border-t pt-5 dark:border-white/10',
            ]) @disabled(!$residentSelected)>
                <legend class="text-(--blue-700) dark:text-(--celadon-500) text-xs font-bold uppercase tracking-wide">
                    Resident profile
                </legend>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">This registers a resident only. Citizens
                    create their own sign-in accounts through public registration.</p>
                <div class="mt-3 grid gap-4 sm:grid-cols-2" data-address-group>
                    <x-form.input light :use-old="$createFailed" name="date_of_birth" label="Date of birth" type="date"
                        required max="2010-12-31" />
                    <x-form.input light :use-old="$createFailed" name="gender" label="Gender" type="select"
                        :options="\App\Models\CitizenProfile::GENDER_OPTIONS" required />
                    <x-form.input light :use-old="$createFailed" name="civil_status" label="Civil status" type="select"
                        :options="array_combine(
                            ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'],
                            ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'],
                        )" required />
                    <x-form.input light :use-old="$createFailed" name="nationality" label="Nationality" required />
                    <x-form.input light :use-old="$createFailed" name="place_of_birth" label="Place of birth" required />
                    <x-form.input light :use-old="$createFailed" id="createUserProvince" name="province" label="Province"
                        type="select" :options="[]" required data-address="province"
                        :value="config('app.resident_address_defaults.province')" />
                    <x-form.input light :use-old="$createFailed" id="createUserCity" name="city_municipality"
                        label="City / municipality" type="select" :options="[]" required data-address="city"
                        :value="config('app.resident_address_defaults.city_municipality')" />
                    <x-form.input light :use-old="$createFailed" id="createUserBarangay" name="barangay" label="Barangay"
                        type="select" :options="[]" required data-address="barangay"
                        :value="config('app.resident_address_defaults.barangay')" />
                    <x-form.input light :use-old="$createFailed" name="zip_code" label="ZIP code" required value="1870" />
                    <x-form.input light :use-old="$createFailed" name="house_number" label="House number (optional)" />
                    <x-form.input light :use-old="$createFailed" name="street" label="Street (optional)" />
                    <x-form.input light :use-old="$createFailed" name="religion" label="Religion (optional)" />
                    <x-form.input light :use-old="$createFailed" name="occupation" label="Occupation (optional)" />
                    <x-form.input light :use-old="$createFailed" name="contact_email" label="Contact email (optional)"
                        type="email" autocomplete="email" />
                    <input type="hidden" name="user_module_return" value="1" @disabled(!$residentSelected)>
                    @if ($walkInRegistration)
                        <input type="hidden" name="walk_in_return" value="1">
                    @endif
                </div>
            </fieldset>

            {{-- Employment (staff / admin only) --}}
            <fieldset id="createUserEmployment" @class([
                'hidden' => $residentSelected,
                'border-(--gray-200) border-t pt-5 dark:border-white/10',
            ]) @disabled($residentSelected)>
                <legend class="text-(--blue-700) dark:text-(--celadon-500) text-xs font-bold uppercase tracking-wide">
                    Employment</legend>

                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    {{-- Filled automatically with the next free ID. It can be edited. --}}
                    <x-form.input light :use-old="$createFailed" name="employee_id" label="Employee ID" required
                        autocomplete="off" placeholder="Enter employee ID" :value="$createFailed ? old('employee_id') : ''" :data-next-employee-id-url="route('admin.users.employee-id-suggestion')" />

                    <x-form.input light :use-old="$createFailed" name="employment_type" label="Employment Type" type="select"
                        :options="$employmentTypes" value="{{ $createFailed ? old('employment_type') : '' }}" required />

                    <x-form.input light :use-old="$createFailed" name="department" label="Department" type="select"
                        :options="[
                            'administration_records' => 'Administration & Records',
                            'barangay_council' => 'Barangay Council',
                            'finance_treasury' => 'Finance & Treasury',
                            'peace_order' => 'Peace & Order',
                            'health_nutrition' => 'Health & Nutrition',
                            'social_welfare' => 'Social Welfare',
                            'disaster_risk_reduction' => 'Disaster Risk Reduction',
                            'environment_infrastructure' => 'Environment & Infrastructure',
                            'others' => 'Others',
                        ]" value="{{ $createFailed ? old('department') : '' }}" required />

                    <div data-other-for="department" class="hidden">
                        <x-form.input light :use-old="$createFailed" name="department_other" label="Specify Department"
                            placeholder="Enter department" />
                    </div>

                    <x-form.input light :use-old="$createFailed" name="position" label="Position" type="select"
                        :options="[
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
                        ]" value="{{ $createFailed ? old('position') : '' }}" required />

                    <div data-other-for="position" class="hidden">
                        <x-form.input light :use-old="$createFailed" name="position_other" label="Specify Position"
                            placeholder="Enter position" />
                    </div>

                    <x-form.input light :use-old="$createFailed" name="office" label="Office (Optional)" type="select"
                        :options="[
                            'office_punong_barangay' => 'Office of the Punong Barangay',
                            'secretarys_office' => 'Barangay Secretary\'s Office',
                            'treasurers_office' => 'Barangay Treasurer\'s Office',
                            'administrative_office' => 'Barangay Administrative Office',
                            'council_office' => 'Barangay Council Office',
                            'peace_order_office' => 'Barangay Peace & Order Office',
                            'health_station' => 'Barangay Health Station',
                            'social_welfare_desk' => 'Social Welfare Desk',
                            'disaster_response_office' => 'Disaster Response Office',
                            'environment_sanitation_office' => 'Environment & Sanitation Office',
                            'others' => 'Others',
                        ]" value="{{ $createFailed ? old('office') : '' }}" />

                    <div data-other-for="office" class="hidden">
                        <x-form.input light :use-old="$createFailed" name="office_other" label="Specify Office"
                            placeholder="Enter office" />
                    </div>

                    @php($hireYears = range(now('Asia/Manila')->year, \App\Models\EmployeeProfile::MIN_HIRE_YEAR))
                    <x-form.input light :use-old="$createFailed" name="hire_year" label="Year hired (optional)"
                        type="select" :options="array_combine($hireYears, $hireYears)" placeholder="Select year" />
                </div>
            </fieldset>

            {{-- Security --}}
            <fieldset id="createUserSecurity" @class([
                'hidden' => $residentSelected,
                'border-(--gray-200) border-t pt-5 dark:border-white/10',
            ]) @disabled($residentSelected)>
                <legend class="text-(--blue-700) dark:text-(--celadon-500) text-xs font-bold uppercase tracking-wide">
                    Security
                </legend>

                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <div class="grid">
                        <x-form.input light :use-old="$createFailed" name="password" label="Password" type="password"
                            required autocomplete="new-password" placeholder="Enter password" minlength="8" maxlength="16" />
                        <x-feedbacks.password-requirement />
                    </div>

                    <x-form.input light :use-old="$createFailed" name="password_confirmation" label="Confirm Password"
                        type="password" required autocomplete="new-password" placeholder="Re-enter your password"
                        maxlength="16" error-message="Passwords do not match." />
                </div>
            </fieldset>
        </div>

        <x-slot:footer>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                @if ($walkInRegistration)
                    <a href="{{ route('admin.permits.index') }}#new-walk-in"
                        class="text-(--blue-700) focus-visible:ring-(--blue-500) inline-flex min-h-10 shrink-0 items-center justify-center rounded-md px-2 text-sm font-medium underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 dark:text-blue-300">Select existing resident</a>
                @endif
                <div class="grid grid-cols-2 gap-3 sm:ml-auto sm:w-96">
                    <button type="button" data-modal-close
                        class="border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-100) focus-visible:ring-(--blue-500) dark:text-(--gray-200) dark:focus-visible:ring-(--celadon-500) w-full rounded-md border px-4 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 dark:border-white/20 dark:bg-transparent dark:hover:bg-white/10">
                        Cancel
                    </button>

                    <x-form.button color="#1F3F7A" hoverColor="#173266" type="submit" :loading-text="$residentSelected ? 'Registering...' : 'Creating account...'"
                        class="w-full">
                        <span
                            id="createUserSubmitLabel">{{ $residentSelected ? 'Register Resident' : 'Create Account' }}</span>
                    </x-form.button>
                </div>
            </div>
        </x-slot:footer>
    </x-admin.modal>
</form>

{{-- Show a "Specify ..." box when "Others" is picked --}}
<script>
    (function() {
        const modal = document.getElementById('createUserModal');
        const employment = document.getElementById('createUserEmployment');

        ['department', 'position', 'office'].forEach((name) => {
            const select = modal.querySelector(`[name="${name}"]`);
            const box = modal.querySelector(`[data-other-for="${name}"]`);
            const input = box.querySelector('input');

            function sync() {
                const show = select.value === 'others';
                box.classList.toggle('hidden', !show);
                input.required = show && !employment.classList.contains('hidden');
                if (!show) input.value = '';
            }

            select.addEventListener('change', sync);
            sync();
        });
    })();
</script>

<script>
    (function() {
        const modal = document.getElementById('createUserModal');
        const role = modal.querySelector('[name="role"]');
        const employment = document.getElementById('createUserEmployment');
        const citizenProfile = document.getElementById('createUserCitizenProfile');
        const security = document.getElementById('createUserSecurity');
        const form = modal.closest('form');
        const residentAction = form.dataset.residentAction;
        const name = modal.querySelector('#createUserName');
        const email = modal.querySelector('[name="email"]');
        const emailField = modal.querySelector('[data-account-email]');
        const phone = modal.querySelector('#createUserPhone');
        const accountReturn = modal.querySelector('[name="user_module_return"]');
        const submitLabel = document.getElementById('createUserSubmitLabel');
        const submitButton = modal.querySelector('[data-loading]');
        const employeeId = modal.querySelector('[name="employee_id"]');
        const createButton = document.querySelector('[data-open-create-user]');
        let employeeIdRequest = null;

        async function loadEmployeeId() {
            if (employeeId.value || employeeIdRequest) return;

            employeeId.setAttribute('aria-busy', 'true');
            employeeIdRequest = fetch(employeeId.dataset.nextEmployeeIdUrl, {
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json'
                    },
                })
                .then((response) => {
                    if (!response.ok) throw new Error(`Employee ID request failed (${response.status}).`);
                    return response.json();
                })
                .then((data) => {
                    if (typeof data.employeeId !== 'string') throw new Error(
                        'Employee ID response was invalid.');
                    employeeId.value = data.employeeId;
                })
                .catch((error) => {
                    console.error(error);
                    showToast('error', 'Unable to load the next employee ID. You can enter one manually.');
                })
                .finally(() => {
                    employeeId.removeAttribute('aria-busy');
                    employeeIdRequest = null;
                });
        }

        createButton.addEventListener('click', () => {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if (role.value !== 'citizen') loadEmployeeId();
        });

        if (!role || !employment) return;

        function sync() {
            const isCitizen = role.value === 'citizen';
            employment.classList.toggle('hidden', isCitizen);
            employment.disabled = isCitizen;
            citizenProfile.classList.toggle('hidden', !isCitizen);
            citizenProfile.disabled = !isCitizen;
            security.classList.toggle('hidden', isCitizen);
            security.disabled = isCitizen;
            emailField.classList.toggle('hidden', isCitizen);
            email.disabled = isCitizen;
            email.required = !isCitizen;
            name.name = isCitizen ? 'full_name' : 'name';
            phone.name = isCitizen ? 'contact_phone' : 'phone';
            accountReturn.disabled = !isCitizen;
            form.action = isCitizen ? residentAction : form.dataset.accountAction;
            submitLabel.textContent = isCitizen ? 'Register Resident' : 'Create Account';
            submitButton.dataset.loadingText = isCitizen ? 'Registering...' : 'Creating account...';
            ['employee_id', 'employment_type', 'department', 'position'].forEach((name) => {
                const input = modal.querySelector(`[name="${name}"]`);
                if (input) input.required = !isCitizen;
            });
            // refresh the "Others" boxes so they are not required while hidden
            ['department', 'position', 'office'].forEach((name) => {
                modal.querySelector(`[name="${name}"]`).dispatchEvent(new Event('change'));
            });
        }

        role.addEventListener('change', sync);
        sync();
    })();
</script>
