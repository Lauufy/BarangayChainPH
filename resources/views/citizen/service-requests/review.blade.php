@if (! ($adminAssisted ?? false))
    {{-- Citizen applications require explicit privacy consent before review. --}}
    @include('legal.partials.application-privacy-consent')
@endif

{{-- REVIEW: shown only after the privacy notice is accepted --}}
<div id="review-content" class="hidden space-y-4">
    <div>
        <h2 id="review-heading" tabindex="-1" class="text-lg font-bold text-(--blue-900) dark:text-(--blue-300)">Review and confirmation</h2>
        <p class="{{ $sub }} mt-0.5">
            @if ($adminAssisted ?? false)
                Check the applicant’s details and application information before submitting.
            @else
                Check your details and application information before submitting.
            @endif
        </p>
    </div>

    {{-- Applicant details --}}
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

    @if ($adminAssisted ?? false)
        <section class="{{ $card }}">
            <h3 class="{{ $h3 }}">Permit validity</h3>
            <p class="{{ $sub }} mt-1">Choose when the permit expires. Printing requires blockchain confirmation and any applicable payment.</p>
            <div class="mt-4 space-y-3">
                <x-approval-pricing :type="$service['type']" />
                <x-form.input light id="walk-in-expires-at" name="expires_at" type="date" label="Valid until"
                    required min="{{ now()->addDay()->toDateString() }}"
                    max="{{ now()->addYears(5)->toDateString() }}" :value="old('expires_at')" />
                @error('expires_at')
                    <p role="alert" class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <div class="flex flex-wrap gap-2">
                    @foreach ($expiryPresets as $months => $label)
                        <button type="button" data-expiry-months="{{ $months }}"
                            class="rounded-md border border-(--gray-300) bg-(--white) px-3 py-1.5 text-xs font-medium text-(--gray-700) transition hover:bg-(--gray-50) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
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

            @if (! ($adminAssisted ?? false))
                <input type="hidden" name="agree_privacy" id="agree_privacy" value="">
            @endif
        </div>
    </section>
</div>
