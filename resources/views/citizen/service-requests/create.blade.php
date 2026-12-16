@extends(($adminAssisted ?? false) ? 'layouts.admin' : 'layouts.citizen')

@section('title', $service['title'])
@section('back_url', $backUrl)
@section('back_title', $backTitle ?? 'Services Requests')

@section('content')
    @php
        $card =
            'border-t border-(--gray-200) py-4 dark:border-(--gray-700) sm:rounded-lg sm:border-0 sm:bg-(--white) sm:p-4 sm:shadow-sm sm:ring-1 sm:ring-(--gray-200) dark:sm:bg-(--gray-800) dark:sm:ring-(--gray-700)';
        $h3 = 'text-base font-bold text-(--blue-900) dark:text-(--blue-300)';
        $h4 = 'text-sm font-bold text-(--blue-900) dark:text-(--blue-300)';
        $sub = 'text-sm text-(--gray-600) dark:text-(--gray-300)';
        $muted = 'text-(--gray-500) dark:text-(--gray-400)';
        $line = 'border-(--gray-200) dark:border-(--gray-700)';
        $btn =
            'inline-flex items-center justify-center rounded-md px-4 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:py-2';
        $requirements = collect($service['requirements'] ?? []);
    @endphp

    <div
        class="sm:pt-15 bg-(--white) ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700) w-full rounded-md px-4 pb-6 pt-10 ring-1 sm:px-6">
        @if ($errors->any())
            <div role="alert"
                class="border-(--red-600) bg-(--white) text-(--red-600) dark:bg-(--gray-800) rounded-md border p-3 text-sm">
                <p class="font-semibold">Please fix the following:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
                @if ($requirements->isNotEmpty())
                    <p class="mt-2">For security, your browser clears chosen files. Please choose them again.</p>
                @endif
            </div>
        @endif

        <div class="p-4 text-center">
            <h1 class="text-(--blue-900) dark:text-(--blue-300) text-2xl font-bold uppercase tracking-wide sm:text-3xl">
                {{ $service['title'] }}
            </h1>
            <p class="{{ $sub }} mx-auto mt-2 max-w-3xl">
                @if ($adminAssisted ?? false)
                    Enter the applicant’s details, inspect identity, complete the application, and attach supporting documents if available.
                @else
                    Review your verified details, complete the required fields, and attach your documents before submitting.
                @endif
            </p>
        </div>

        <div class="mb-4 px-0 py-2 sm:px-4 sm:py-3">
            <x-form.stepper id="apply-stepper" :steps="$steps" :current="$startStep" :title="$service['title']" />
        </div>

        <form id="apply-form" data-validate data-validation-steps method="POST"
            action="{{ $formAction }}" enctype="multipart/form-data" novalidate>
            @csrf
            @if ($adminAssisted ?? false)
                <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
            @endif

            <div data-panel="1" class="space-y-4">
                @include('citizen.service-requests.app-info', ['prefix' => 'profile_', 'editable' => $adminAssisted ?? false])
                @include('citizen.service-requests.app-details')
                @if ($adminAssisted ?? false)
                    <section class="{{ $card }} space-y-4" aria-labelledby="walk-in-check-heading">
                        <div>
                            <h3 id="walk-in-check-heading" class="{{ $h3 }}">Identity and applicant confirmation</h3>
                            <p class="{{ $sub }} mt-1">Record how staff checked the applicant’s identity and how the applicant confirmed consent.</p>
                        </div>
                        @if ($registeredResident ?? null)
                            <label class="flex items-start gap-3 text-sm text-(--gray-800) dark:text-(--gray-100)">
                                <input type="checkbox" name="account_match_confirmed" value="1" required @checked(old('account_match_confirmed')) class="mt-0.5 size-4 rounded border-(--gray-400) text-(--blue-700) focus:ring-(--blue-600)">
                                <span>I checked the applicant’s original ID and confirm this is the applicant’s existing account.</span>
                            </label>
                            @error('account_match_confirmed')<p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                        @endif
                        <x-form.input light name="verification_method" label="Identity verification method" type="select" required :options="$verificationMethods" :value="old('verification_method')" />
                        <x-form.input light name="consent_method" label="Consent provided by resident" type="select" required :options="['verbal' => 'Verbal confirmation', 'written' => 'Written consent']" :value="old('consent_method')" />
                        <label class="flex items-start gap-3 text-sm text-(--gray-800) dark:text-(--gray-100)">
                            <input type="checkbox" name="applicant_confirmed" value="1" required @checked(old('applicant_confirmed')) class="mt-0.5 size-4 rounded border-(--gray-400) text-(--blue-700) focus:ring-(--blue-600)">
                            <span>Staff/admin reviewed these details and confirmed the application is accurate.</span>
                        </label>
                        @error('applicant_confirmed')<p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </section>
                @endif
                @if ($requirements->isNotEmpty())
                    @include('citizen.service-requests.documents')
                @endif
            </div>

            <section data-panel="2" class="hidden space-y-3" aria-labelledby="document-preview-heading">
                <h2 id="document-preview-heading" class="{{ $h3 }}">Preview your document</h2>
                @include('citizen.service-requests.preview')
            </section>

            <div data-panel="{{ count($steps) }}" class="hidden">
                @include('citizen.service-requests.review')
            </div>
        </form>

        {{-- Actions (mobile: fixed bottom bar) --}}
        <div id="actions-bar"
            class="{{ $line }} bg-(--white) dark:bg-(--gray-800) fixed inset-x-0 bottom-0 z-20 flex gap-2 border-t p-3 shadow-[0_-2px_8px_rgba(0,0,0,0.06)] sm:static sm:z-auto sm:justify-end sm:border-0 sm:bg-transparent sm:p-0 sm:pt-2 sm:shadow-none dark:sm:bg-transparent">
            <a id="back-button" href="{{ $backUrl }}"
                class="{{ $btn }} border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700) flex-1 border sm:flex-none">Back</a>

            <div id="next-wrap" class="flex-2 sm:flex-none">
                <button type="button" id="next-button"
                    class="{{ $btn }} bg-(--blue-600) text-(--white) hover:bg-(--blue-700) focus-visible:ring-(--blue-600) w-full sm:w-auto sm:min-w-36">Next</button>
            </div>

            <div id="submit-wrap" class="flex-2 hidden sm:flex-none">
                <button type="submit" form="apply-form" id="submit-button" data-loading data-loading-text="{{ ($adminAssisted ?? false) ? 'Submitting application...' : 'Submitting...' }}"
                    class="{{ $btn }} bg-(--green-700) text-(--white) hover:bg-(--green-600) focus-visible:ring-(--green-500) w-full disabled:opacity-60 sm:w-auto sm:min-w-36">Submit</button>
            </div>
        </div>
    </div>

    @if ($adminAssisted ?? false)
        <p role="note" class="mt-4 rounded-md border border-(--blue-200) bg-(--blue-50) px-4 py-3 text-sm text-(--gray-800) dark:border-(--blue-800) dark:bg-[color-mix(in_srgb,var(--blue-900)_40%,transparent)] dark:text-(--gray-200)">
            @if ($registeredResident ?? null)
                This application will be linked to the confirmed resident account. No new account or profile will be created.
            @else
                This application is saved without creating a resident profile or online account.
            @endif
        </p>
    @else
        <div
            class="border-(--blue-200) bg-(--blue-50) text-(--gray-800) dark:border-(--blue-800) dark:text-(--gray-200) mt-4 rounded-md border px-4 py-3 text-sm dark:bg-[color-mix(in_srgb,var(--blue-900)_40%,transparent)]">
            Need to correct your profile? Update it through your
            <a href="{{ route('citizen.profile') }}"
                class="text-(--blue-700) hover:text-(--blue-800) dark:text-(--blue-300) dark:hover:text-(--blue-200) font-semibold underline">verified
                profile page</a>
            before applying.
        </div>
    @endif

    <script>
        (() => {
            const $ = (id) => document.getElementById(id);
            const all = (sel) => document.querySelectorAll(sel);
            const form = $('apply-form');
            const LAST = {{ count($steps) }};
            const purposeTemplate = @json($service['purpose_template']);
            const applicantFieldsEditable = @json($adminAssisted ?? false);
            const applicationDate = new Date(@json(now('Asia/Manila')->toDateString()) + 'T00:00:00');
            const preview = $('certificate-preview');
            let step = 1;

            const requiresPrivacyConsent = !applicantFieldsEditable;
            const privacy = requiresPrivacyConsent ? $('agree_privacy') : null;
            const privacyDialog = $('application-privacy-consent-dialog');
            const syncPrivacy = () => {
                const ok = !requiresPrivacyConsent || privacy.value === '1';
                $('review-content').classList.toggle('hidden', !ok);
                form.querySelector('[name="agree_truth"]').required = ok;
                $('submit-wrap').classList.toggle('hidden', !(step === LAST && ok));

                $('actions-bar').hidden = !ok;

                if (requiresPrivacyConsent && !ok && !privacyDialog.open) privacyDialog.showModal();
            };
            if (requiresPrivacyConsent) {
                $('privacy-accept').addEventListener('click', () => {
                    privacy.value = '1';
                    privacyDialog.close();
                    syncPrivacy();
                    $('review-heading').focus({
                        preventScroll: true
                    });
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                });

                function cancelPrivacyConsent() {
                    privacy.value = '';
                    if (privacyDialog.open) privacyDialog.close();
                    goTo(LAST - 1);
                }
                $('privacy-cancel').addEventListener('click', cancelPrivacyConsent);
                privacyDialog.addEventListener('cancel', (event) => {
                    event.preventDefault();
                    cancelPrivacyConsent();
                });
            }

            // Value of an application field ("Others" uses the description box)
            const answer = (key) => {
                const field = $('f-' + key);
                if (field.disabled) return '';
                if (field.type === 'tel' && field.value) return '+63' + field.value;
                return field.dataset.other && field.value === 'Others' ? $('f-' + key + '_other').value : field
                    .value;
            };

            // Show "Please describe" only when "Others" is picked
            all('[data-other]').forEach((select) => {
                const sync = () => {
                    const on = select.value === 'Others';
                    $('other-' + select.dataset.other).classList.toggle('hidden', !on);
                    const description = $('f-' + select.dataset.other + '_other');
                    description.required = on;
                    description.disabled = !on;
                };
                select.addEventListener('change', sync);
                sync();
            });

            all('[data-depends-on]').forEach((wrapper) => {
                const source = $('f-' + wrapper.dataset.dependsOn);
                const field = wrapper.querySelector('input');
                const sync = () => {
                    field.disabled = source.value !== wrapper.dataset.when;
                    wrapper.hidden = field.disabled;
                };
                source.addEventListener('change', sync);
                sync();
            });
            all('[data-required-for-renewal]').forEach((file) => {
                const source = $('f-application_type');
                const sync = () => file.required = source.value === 'Renewal';
                source.addEventListener('change', sync);
                sync();
            });

            all('[data-expiry-months]').forEach((preset) => {
                preset.addEventListener('click', () => {
                    const date = new Date(applicationDate);
                    const day = date.getDate();
                    const months = Number(preset.dataset.expiryMonths);

                    date.setDate(1);
                    date.setMonth(date.getMonth() + months);
                    date.setDate(Math.min(day, new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate()));

                    form.elements.namedItem('expires_at').value = [
                        date.getFullYear(),
                        String(date.getMonth() + 1).padStart(2, '0'),
                        String(date.getDate()).padStart(2, '0'),
                    ].join('-');
                });
            });

            const applicantValue = (key) => form.querySelector(`[name="profile_${key}"]`)?.value.trim() ?? '';

            function applicantAge() {
                const value = applicantValue('date_of_birth');
                if (!value) return '';

                const birthDate = new Date(value + 'T00:00:00');
                const today = applicationDate;
                let age = today.getFullYear() - birthDate.getFullYear();
                if (today.getMonth() < birthDate.getMonth()
                    || (today.getMonth() === birthDate.getMonth() && today.getDate() < birthDate.getDate())) {
                    age--;
                }

                return age >= 0 ? String(age) : '';
            }

            function syncApplicantSummary() {
                if (!applicantFieldsEditable) return;

                const seniorRate = form.querySelector('[data-senior-rate]');
                if (seniorRate) {
                    const eligible = Number(applicantAge()) >= Number(seniorRate.dataset.minAge);
                    seniorRate.hidden = !eligible;
                    const manual = form.querySelector('[data-manual-discount]');
                    if (manual) {
                        manual.hidden = manual.disabled = eligible;
                        if (eligible) manual.querySelector('select').value = '';
                    }
                }

                const valueFor = (key) => key === 'age' ? applicantAge() : applicantValue(key);
                all('[data-applicant-display]').forEach((field) => {
                    field.value = valueFor(field.dataset.applicantDisplay);
                });
                all('[data-applicant-review]').forEach((field) => {
                    field.value = valueFor(field.dataset.applicantReview);
                });
                all('[data-applicant]').forEach((field) => {
                    field.textContent = valueFor(field.dataset.applicant) || '________';
                });
                preview?.contentDocument?.querySelectorAll('[data-applicant]').forEach((field) => {
                    field.textContent = valueFor(field.dataset.applicant) || '________';
                });
            }

            function updatePreview() {
                syncApplicantSummary();
                if (!preview) {
                    $('preview-purpose').textContent = (PURPOSE && answer(PURPOSE)) || '—';
                    return;
                }

                const page = preview.contentDocument;
                if (!page?.querySelector('main')) return;
                page.querySelectorAll('u, .line').forEach((element) => {
                    const key = element.dataset.field ?? element.textContent.match(/^\[\[(\w+)\]\]$/)?.[1];
                    if (!key) return;
                    element.dataset.field = key;
                    const value = key === 'other_purpose' ?
                        ($('f-purpose').value === 'Others' ? answer('purpose') : '') :
                        answer(key);
                    element.textContent = value || '________';
                });
                const business = $('f-application_type');
                const choice = business?.value ?? $('f-purpose')?.value;
                page.querySelectorAll('[data-choice]').forEach((mark) => {
                    const selected = choice === mark.dataset.choice;
                    mark.textContent = selected ? 'X' : '';
                });
            }
            preview?.addEventListener('load', updatePreview);
            all('[data-applicant-input]').forEach((field) => {
                field.addEventListener('input', syncApplicantSummary);
                field.addEventListener('change', syncApplicantSummary);
            });

            function goTo(next) {
                step = next;
                all('[data-panel]').forEach((p) => p.classList.toggle('hidden', Number(p.dataset.panel) !== step));
                Stepper.set('apply-stepper', step);
                $('next-wrap').classList.toggle('hidden', step === LAST);

                // Bar is visible on every step; on the last step syncPrivacy decides
                $('actions-bar').hidden = false;
                $('submit-wrap').classList.add('hidden');
                if (step === LAST) syncPrivacy();

                if (step === 2) updatePreview();
                if (step === LAST) {
                    all('[data-review]').forEach((el) => el.value = answer(el.dataset.review));
                    syncApplicantSummary();
                    all('[data-review-file]').forEach((el) => el.value = $('req-' + el.dataset.reviewFile).files[0]
                        ?.name || 'No file');
                }
                window.scrollTo({
                    top: 0,
                    behavior: 'smooth'
                });
            }

            // Next: only if every field on this step is valid
            $('next-button').addEventListener('click', () => {
                const panel = form.querySelector(`[data-panel="${step}"]`);
                if (FormValidation.validatePanel(panel)) goTo(step + 1);
            });

            $('back-button').addEventListener('click', (event) => {
                if (step > 1) {
                    event.preventDefault();
                    goTo(step - 1);
                }
            });

            // Enter goes to the next step instead of submitting
            form.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && e.target.tagName === 'INPUT' && step < LAST) {
                    e.preventDefault();
                    $('next-button').click();
                }
            });

            // Submit only on the last step after the privacy notice is accepted;
            // jump back to any invalid hidden field
            form.addEventListener('submit', (e) => {
                if (step !== LAST || privacy.value !== '1') {
                    e.preventDefault();
                    return;
                }
                for (const panel of form.querySelectorAll('[data-panel]')) {
                    if (!FormValidation.validatePanel(panel)) {
                        e.preventDefault();
                        goTo(Number(panel.dataset.panel));
                        panel.querySelector('[aria-invalid="true"]')?.focus();
                        return;
                    }
                }
                $('submit-button').disabled = true;
            });

            goTo({{ $startStep }});
        })();
    </script>
@endsection
@section('hide_footer', true)
