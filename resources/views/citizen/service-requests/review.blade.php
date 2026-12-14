{{-- PRIVACY CONSENT: the modal opens when the review step is reached. --}}
@include('legal.partials.application-privacy-consent')

{{-- REVIEW: shown only after the privacy notice is accepted --}}
<div id="review-content" class="hidden space-y-4">
    <div>
        <h2 id="review-heading" tabindex="-1" class="text-lg font-bold text-(--blue-900) dark:text-(--blue-300)">Review and confirmation</h2>
        <p class="{{ $sub }} mt-0.5">Check your details and application information before submitting.</p>
    </div>

    @unless ($adminAssisted ?? false)
        <section class="{{ $card }}">
            <h3 class="{{ $h3 }}">Service fee</h3>
            <p class="{{ $sub }} mt-1">
                {{ ! isset($fee) ? 'Fee not yet configured. No payment is due at submission.' : ($fee->amount === '0.00' ? 'Free service' : '₱'.$fee->amount.' · Review the final fee in My Applications after submitting.') }}
            </p>
        </section>
    @endunless

    {{-- Verified profile --}}
    @include('citizen.service-requests.app-info', ['prefix' => 'review_profile_'])

    {{-- Application details (filled in by the page script from data-review) --}}
    <section class="{{ $card }}">
        <h3 class="{{ $h3 }}">
            {{ $slug === 'business-clearance' ? 'Applicant information' : 'Application details' }}
        </h3>

        <div class="mt-4 flex flex-wrap gap-4">
            @foreach ($fields as $f)
                <div @class([
                    'min-w-0 grow basis-full',
                    'sm:basis-[calc(50%-0.5rem)]' => empty($f['wide']),
                ])>
                    <x-form.input :id="'rv-f-' . $f['key']" :name="'review_' . $f['key']" :label="$f['label']" :type="$f['type'] === 'textarea' ? 'textarea' : 'text'"
                        :data-review="$f['key']" :use-old="false" light raised disabled />
                </div>
            @endforeach
        </div>
    </section>

    {{-- Uploaded files (filled in by the page script from data-review-file) --}}
    @if ($requirements->isNotEmpty())
        <section class="{{ $card }}">
            <h3 class="{{ $h3 }}">Supporting documents</h3>

            <div @class(['mt-4 grid gap-4', 'sm:grid-cols-2' => $requirements->count() > 1])>
                @foreach ($requirements as $key => $label)
                    <x-form.input :id="'rv-req-' . $key" :name="'review_req_' . $key" :label="$label" :data-review-file="$key"
                        :use-old="false" light raised disabled />
                @endforeach
            </div>
        </section>
    @endif

    <section class="{{ $card }}">
        <h3 class="{{ $h3 }}">Confirmation notice</h3>
        <p class="mt-2 text-sm leading-6 text-(--gray-700) dark:text-(--gray-200)">
            By submitting your permit application, you confirm that you have read and agree to our
            <a href="{{ route('terms') }}" target="_blank" rel="noopener"
                class="font-semibold text-(--blue-700) underline transition hover:text-(--blue-900) dark:text-(--blue-300) dark:hover:text-(--blue-100)">Terms
                of Service</a>
            and
            <a href="{{ route('privacy') }}" target="_blank" rel="noopener"
                class="font-semibold text-(--blue-700) underline transition hover:text-(--blue-900) dark:text-(--blue-300) dark:hover:text-(--blue-100)">Privacy
                Policy</a>,
            and you consent to the processing of your application data and supporting documents as described in them.
        </p>

        <div class="mt-3 space-y-3 text-sm text-(--gray-700) dark:text-(--gray-200)">
            <x-form.checkbox name="agree_truth" required class="aria-invalid:border-(--red-600)"
                data-error-message="Confirm that the application details and supporting documents are accurate and valid.">
                I confirm that all information and supporting documents submitted for this permit request are true, accurate, and valid.
            </x-form.checkbox>
            <p id="agree_truth-error" data-error-for="agree_truth" class="text-sm text-(--red-600) empty:hidden"></p>

            {{-- Set to 1 when the user presses "I accept" on the privacy notice. Validate with the "accepted" rule on the server. --}}
            <input type="hidden" name="agree_privacy" id="agree_privacy" value="">
        </div>
    </section>
</div>
