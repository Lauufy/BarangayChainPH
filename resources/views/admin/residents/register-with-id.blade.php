@extends('layouts.admin')

@section('title', 'Register Resident and Verify ID')

@section('content')
    @php
        $documentTypeOptions = array_combine(array_keys($documentTypes), array_keys($documentTypes));
    @endphp

    <div class="admin-module space-y-5">
        <x-admin.page-header title="Register Resident + Verify ID"
            text="Create a resident profile without a login account, inspect both sides of their ID, and verify them in person.">
            <a href="{{ route('admin.permits.index') }}"
                class="inline-flex h-10 items-center rounded-lg border border-(--gray-300) px-4 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-50) dark:border-white/15 dark:text-(--off-white) dark:hover:bg-white/5">
                Back to Permits & Clearances
            </a>
        </x-admin.page-header>

        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-(--red-600) bg-(--white) p-4 text-sm text-(--red-700) dark:bg-(--blue-850) dark:text-(--red-300)">
                <p class="font-semibold">Please fix the following before submitting:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
                <p class="mt-2">For security, selected ID files must be captured or uploaded again after a validation error.</p>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.residents.store-with-id') }}" enctype="multipart/form-data"
            class="space-y-6" data-validate>
            @csrf

            <section class="space-y-4 rounded-xl border border-(--gray-200) bg-(--white) p-5 shadow-sm dark:border-white/10 dark:bg-(--blue-850) sm:p-7"
                aria-labelledby="resident-details-heading">
                <div>
                    <h2 id="resident-details-heading" class="text-lg font-semibold text-(--blue-900) dark:text-(--off-white)">Resident details</h2>
                    <p class="mt-1 text-sm text-(--gray-600) dark:text-(--off-white)/70">This creates a profile only. It does not create login credentials.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-form.input light name="full_name" label="Full name on ID" required autocomplete="name" />
                    <x-form.input light name="date_of_birth" label="Date of birth on ID" type="date" required max="2010-12-31" />
                    <x-form.input light name="gender" label="Gender" type="select" required :options="\App\Models\CitizenProfile::GENDER_OPTIONS" />
                    <x-form.input light name="civil_status" label="Civil status" type="select" required
                        :options="['Single' => 'Single', 'Married' => 'Married', 'Widowed' => 'Widowed', 'Separated' => 'Separated', 'Divorced' => 'Divorced']" />
                    <x-form.input light name="nationality" label="Nationality" required />
                    <x-form.input light name="place_of_birth" label="Place of birth" required />
                    <x-form.input light name="contact_phone" label="Mobile number (optional)" type="tel" prefix="+63" />
                    <x-form.input light name="contact_email" label="Email (optional)" type="email" autocomplete="email" />
                    <x-form.input light name="religion" label="Religion (optional)" />
                    <x-form.input light name="occupation" label="Occupation (optional)" />
                    <x-form.input light name="house_number" label="House / lot number (optional)" />
                    <x-form.input light name="street" label="Street (optional)" />
                    <x-form.input light name="barangay" label="Barangay" required />
                    <x-form.input light name="city_municipality" label="City / Municipality" required />
                    <x-form.input light name="province" label="Province" required />
                    <x-form.input light name="zip_code" label="ZIP code" required />
                </div>

                <div class="space-y-3 border-t border-(--gray-200) pt-4 dark:border-white/10">
                    <h3 class="font-semibold text-(--blue-900) dark:text-(--off-white)">Duplicate check and staff verification</h3>
                    <label class="flex items-start gap-3 text-sm text-(--gray-800) dark:text-(--gray-100)">
                        <input type="checkbox" name="account_not_found" value="1" required @checked(old('account_not_found'))
                            class="mt-0.5 size-4 rounded border-(--gray-400) text-(--blue-700) focus:ring-(--blue-600)">
                        <span>I searched the resident registry and confirmed there is no existing profile for this applicant.</span>
                    </label>
                    @error('account_not_found')<p role="alert" class="text-sm text-(--red-600)">{{ $message }}</p>@enderror
                    <label class="flex items-start gap-3 text-sm text-(--gray-800) dark:text-(--gray-100)">
                        <input type="checkbox" name="original_id_checked" value="1" required @checked(old('original_id_checked'))
                            class="mt-0.5 size-4 rounded border-(--gray-400) text-(--blue-700) focus:ring-(--blue-600)">
                        <span>I inspected the applicant’s original ID and confirmed the entered name and date of birth against it.</span>
                    </label>
                    @error('original_id_checked')<p role="alert" class="text-sm text-(--red-600)">{{ $message }}</p>@enderror
                    <label class="flex items-start gap-3 text-sm text-(--gray-800) dark:text-(--gray-100)">
                        <input type="checkbox" name="id_capture_consent" value="1" required @checked(old('id_capture_consent'))
                            class="mt-0.5 size-4 rounded border-(--gray-400) text-(--blue-700) focus:ring-(--blue-600)">
                        <span>The applicant consented to staff capturing both ID sides for immediate in-person verification. The captured files will not be stored or attached to the profile.</span>
                    </label>
                    @error('id_capture_consent')<p role="alert" class="text-sm text-(--red-600)">{{ $message }}</p>@enderror
                </div>
            </section>

            <section class="space-y-4 rounded-xl border border-(--gray-200) bg-(--white) p-5 shadow-sm dark:border-white/10 dark:bg-(--blue-850) sm:p-7"
                aria-labelledby="id-capture-heading">
                <div>
                    <h2 id="id-capture-heading" class="text-lg font-semibold text-(--blue-900) dark:text-(--off-white)">Capture ID front and back</h2>
                    <p class="mt-1 text-sm text-(--gray-600) dark:text-(--off-white)/70">Use the webcam, an external camera, or upload each side. Images are validated for this request only and are not retained.</p>
                </div>

                <x-form.input light raised name="document_type" label="Type of ID" type="select" required
                    placeholder="Select" error-message="Choose the type of ID you are capturing."
                    :options="$documentTypeOptions" :value="old('document_type')" />

                @error('document_type')<p role="alert" class="text-sm text-(--red-600)">{{ $message }}</p>@enderror

                <fieldset id="id-fields" class="hidden space-y-4" disabled>
                    <x-scanner.id-scanner target="document" target-back="document_back" upload-target="id-uploads" />
                    <div id="id-uploads" class="space-y-4">
                        <x-form.upload-docu name="document" id="document" label="Front of ID" accept=".jpg,.jpeg,.png,.pdf"
                            :max-mb="5" text="Choose or capture the front of the ID" capture="environment"
                            data-id-upload="front" data-error-message="Capture or upload the front of the ID." required />

                        <div id="id-back-upload" class="space-y-3" hidden>
                            <x-form.upload-docu name="document_back" id="document_back" label="Back of ID" accept=".jpg,.jpeg,.png,.pdf"
                                :max-mb="5" text="Choose or capture the back of the ID" capture="environment"
                                data-id-upload="back" data-error-message="Capture or upload the back of the ID." disabled />
                        </div>
                    </div>
                </fieldset>
                @error('document')<p role="alert" class="text-sm text-(--red-600)">{{ $message }}</p>@enderror
                @error('document_back')<p role="alert" class="text-sm text-(--red-600)">{{ $message }}</p>@enderror
            </section>

            <div class="flex flex-wrap gap-3">
                <x-form.button color="#1F3F7A" hover-color="#173266" type="submit" loading-text="Registering and verifying...">
                    Register Resident + Verify ID
                </x-form.button>
                <a href="{{ route('admin.permits.index') }}"
                    class="inline-flex h-11 items-center rounded-lg border border-(--gray-300) px-4 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-50) dark:border-white/15 dark:text-(--off-white) dark:hover:bg-white/5">
                    Cancel
                </a>
            </div>
        </form>
    </div>

    <script @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
        (() => {
            const typeSelect = document.getElementById('document_type');
            const idFields = document.getElementById('id-fields');
            const frontInput = document.getElementById('document');
            const backInput = document.getElementById('document_back');
            const backUpload = document.getElementById('id-back-upload');
            const documentTypes = @js($documentTypes);

            function syncIdFields(resetFiles) {
                const type = documentTypes[typeSelect.value];
                const hasBack = Boolean(type?.has_back);
                idFields.disabled = !type;
                idFields.classList.toggle('hidden', !type);
                backUpload.hidden = !hasBack;
                frontInput.disabled = !type;
                frontInput.required = Boolean(type);
                backInput.disabled = !type || !hasBack;
                backInput.required = Boolean(type) && hasBack;
                document.getElementById('document-label').textContent = type?.front_label ?? 'Front of ID';

                if (resetFiles) {
                    for (const input of [frontInput, backInput]) {
                        input.value = '';
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    idFields.dispatchEvent(new Event('reset-scanner'));
                }
            }

            typeSelect.addEventListener('change', () => syncIdFields(true));
            syncIdFields(false);
        })();
    </script>
@endsection
