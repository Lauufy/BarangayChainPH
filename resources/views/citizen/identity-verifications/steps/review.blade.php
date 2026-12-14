{{-- STEP 4: Ask for privacy consent in a modal before showing the review. --}}
<div data-panel="4" class="hidden space-y-3">

    @include('legal.partials.identity-privacy-consent')

    {{-- Review is shown only after privacy consent is accepted. --}}
    <div id="review-content" class="hidden space-y-3">
        <section
            class="rounded-lg bg-(--white) p-4 shadow-sm ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">
            <h3 id="review-heading" tabindex="-1" class="text-base font-bold text-(--blue-900) dark:text-(--blue-300)">Your details</h3>
            <dl class="mt-3 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Full name</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">{{ auth()->user()->name }}</dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Email</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">
                        {{ auth()->user()->email ?? ($formDetails['email'] ?? '—') }}</dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Phone</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">{{ $formDetails['phone'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Date of birth</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">
                        {{ filled($formDetails['date_of_birth'] ?? null) ? \Illuminate\Support\Carbon::parse($formDetails['date_of_birth'])->format('M j, Y') : '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Gender</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">{{ $formDetails['gender'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Civil status</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">{{ $formDetails['civil_status'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Nationality</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">{{ $formDetails['nationality'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Place of birth</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">{{ $formDetails['place_of_birth'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Religion</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">{{ $formDetails['religion'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Occupation</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">{{ $formDetails['occupation'] ?? '—' }}</dd>
                </div>
                <div class="sm:col-span-2 lg:col-span-3">
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">Address</dt>
                    <dd class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)">
                        {{ collect([$formDetails['house_number'] ?? null, $formDetails['barangay'] ?? null, $formDetails['city_municipality'] ?? null, $formDetails['province'] ?? null, $formDetails['zip_code'] ?? null])->filter()->implode(', ') ?:'—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-(--gray-500) dark:text-(--gray-400)">ID type</dt>
                    <dd id="review-type" class="mt-1 font-medium text-(--gray-900) dark:text-(--gray-50)"></dd>
                </div>
            </dl>
        </section>

        <section
            class="rounded-lg bg-(--white) p-4 shadow-sm ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">
            <h3 class="text-base font-bold text-(--blue-900) dark:text-(--blue-300)">Photos</h3>
            <div class="mt-3 grid grid-cols-2 gap-4 sm:grid-cols-3">
                <figure>
                    <div
                        class="flex h-32 items-center justify-center overflow-hidden rounded-md bg-(--gray-50) ring-1 ring-(--gray-200) dark:bg-(--gray-900) dark:ring-(--gray-700)">
                        <img id="review-id-front" alt="Front of your ID" class="hidden h-full w-full object-contain">
                        <span id="review-id-front-empty"
                            class="px-2 text-center text-xs text-(--gray-500) dark:text-(--gray-400)"></span>
                    </div>
                    <figcaption class="mt-2 text-xs text-(--gray-500) dark:text-(--gray-400)" id="review-front-label">Front of ID</figcaption>
                </figure>
                <figure>
                    <div
                        class="flex h-32 items-center justify-center overflow-hidden rounded-md bg-(--gray-50) ring-1 ring-(--gray-200) dark:bg-(--gray-900) dark:ring-(--gray-700)">
                        <img id="review-id-back" alt="Back of your ID" class="hidden h-full w-full object-contain">
                        <span id="review-id-back-empty"
                            class="px-2 text-center text-xs text-(--gray-500) dark:text-(--gray-400)"></span>
                    </div>
                    <figcaption class="mt-2 text-xs text-(--gray-500) dark:text-(--gray-400)">Back of ID</figcaption>
                </figure>
                <figure>
                    <div
                        class="flex h-32 items-center justify-center overflow-hidden rounded-md bg-(--gray-50) ring-1 ring-(--gray-200) dark:bg-(--gray-900) dark:ring-(--gray-700)">
                        <img id="review-selfie" alt="Your selfie" class="hidden h-full w-full object-contain">
                    </div>
                    <figcaption class="mt-2 text-xs text-(--gray-500) dark:text-(--gray-400)">Face photo</figcaption>
                </figure>
            </div>
        </section>

        <section
            class="rounded-lg bg-(--white) p-4 shadow-sm ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">
            <h3 class="text-base font-bold text-(--blue-900) dark:text-(--blue-300)">Confirmation notice</h3>
            <p class="mt-2 text-sm leading-6 text-(--gray-700) dark:text-(--gray-200)">
                By submitting your identity verification, you confirm that you have read and agree to our
                <a href="{{ route('terms') }}" target="_blank" rel="noopener"
                    class="font-semibold text-(--blue-700) underline transition hover:text-(--blue-900) dark:text-(--blue-300) dark:hover:text-(--blue-100)">Terms
                    of Service</a>
                and
                <a href="{{ route('privacy') }}" target="_blank" rel="noopener"
                    class="font-semibold text-(--blue-700) underline transition hover:text-(--blue-900) dark:text-(--blue-300) dark:hover:text-(--blue-100)">Privacy
                    Policy</a>,
                and you consent to the processing of your personal data as described in them.
            </p>

            <div class="mt-3 space-y-3 text-sm text-(--gray-700) dark:text-(--gray-200)">
                <x-form.checkbox name="agree_truth" required
                    data-error-message="Confirm that the details and photos belong to you.">
                    I confirm that the information, ID, and photo I submitted are true and belong to me.
                </x-form.checkbox>
                <p id="agree_truth-error" class="text-sm text-(--red-600) empty:hidden"></p>

                {{-- Set to 1 when the user presses "I accept" on the privacy notice. Validate with the "accepted" rule on the server. --}}
                <input type="hidden" name="agree_privacy" id="agree_privacy" value="">
            </div>
        </section>
    </div>
</div>
