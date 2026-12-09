@php
    $retryPhoto = session('resident_photo_id') === $resident->id && $errors->hasBag('residentPhoto');
    $photoErrors = $retryPhoto ? $errors->getBag('residentPhoto') : new \Illuminate\Support\MessageBag;
    $issuanceToken = $returnPage !== 'details' ? request()->query('issue_on_verification') : null;
    $autoIssue = $resident->acceptsRegistrationIssuance(auth()->user(), $issuanceToken);
@endphp
<form method="POST" action="{{ route('admin.residents.verify-in-person', $resident) }}"
    enctype="multipart/form-data" data-resident-photo>
    @csrf
    <input type="hidden" name="return_page" value="{{ $returnPage }}">
    <input type="hidden" name="verification_version" value="{{ $resident->inPersonVerificationVersion() }}">
    @if ($autoIssue)
        <input type="hidden" name="issue_on_verification" value="{{ $issuanceToken }}">
    @endif

    <x-admin.modal id="takeResidentPhotoModal" :title="$photoTitle ?? 'Take Resident Photo'" :subtitle="$resident->resident_number"
        :open="$open" :close-on-backdrop="false" size="max-w-xl">
        <div class="space-y-5 p-5 sm:px-6">
            @if ($retryPhoto)
                <x-feedbacks.form-errors bag="residentPhoto" />
            @endif

            <dl class="grid gap-3 rounded-lg bg-slate-50 p-4 text-sm sm:grid-cols-2 dark:bg-white/5">
                <div>
                    <dt class="text-slate-600 dark:text-slate-300">Full name</dt>
                    <dd class="mt-1 font-semibold">{{ $resident->full_name }}</dd>
                </div>
                <div>
                    <dt class="text-slate-600 dark:text-slate-300">Date of birth</dt>
                    <dd class="mt-1 font-semibold">{{ $resident->date_of_birth->format('F j, Y') }}</dd>
                </div>
            </dl>

            <fieldset class="space-y-3">
                <legend class="mb-3 text-sm font-semibold">Confirm the in-person check</legend>
                @foreach ([
                    'original_id_checked' => 'I inspected the resident’s original ID.',
                    'name_and_birth_date_confirmed' => 'The name and date of birth match the ID.',
                    'photo_consent' => 'The resident consented to having their photo taken.',
                ] as $field => $label)
                    <label class="flex items-start gap-3 text-sm">
                        <input type="checkbox" name="{{ $field }}" value="1" required @checked($retryPhoto && old($field))
                            @if ($photoErrors->has($field)) aria-invalid="true" @endif
                            @class(['mt-0.5 size-4 shrink-0 rounded accent-(--blue-700)', 'outline-2 outline-red-500' => $photoErrors->has($field)])>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </fieldset>

            @if ($autoIssue)
                <p class="text-sm text-slate-600 dark:text-slate-300">After verification, the resident’s sign-in details will appear once.</p>
            @endif

            <div class="space-y-3">
                <input type="file" name="photo" accept="image/jpeg,image/png" hidden>
                <div data-photo-idle class="text-center">
                    <p class="mb-3 text-sm">Confirm the resident’s photo consent to open the face scan.</p>
                    <x-form.button type="button" data-photo-start color="blue">Open Camera</x-form.button>
                </div>
                <x-identity.face-camera />
                <div data-photo-result
                    class="relative mx-auto hidden aspect-square w-64 max-w-full overflow-hidden rounded-full border-2 border-(--gray-300) bg-(--gray-900) sm:w-72">
                    <div data-photo-preview class="h-full w-full"></div>
                    <button type="button" data-photo-retake
                        class="absolute inset-x-0 bottom-0 bg-black/70 py-4 text-sm font-semibold text-white hover:bg-black/85 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-(--blue-300)">
                        Retake
                    </button>
                </div>
                <p data-photo-error role="alert" class="text-center text-sm font-medium text-red-700 dark:text-red-300"></p>
                <noscript><p class="text-sm">Enable JavaScript to take a resident photo.</p></noscript>
            </div>
        </div>

        <x-slot:footer>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" data-modal-close
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 dark:border-white/25">
                    Cancel
                </button>
                <x-form.button type="submit" color="blue" loading-text="Verifying resident...">
                    {{ $autoIssue ? 'Verify and Issue Sign-In Details' : 'Verify Resident' }}
                </x-form.button>
            </div>
        </x-slot:footer>
    </x-admin.modal>
</form>
