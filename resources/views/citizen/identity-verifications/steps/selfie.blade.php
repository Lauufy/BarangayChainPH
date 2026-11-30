{{-- STEP 3: Selfie (live camera, circular face check) --}}
@php
    $hasSelfie = filled($draft['selfie_path'] ?? null) && ($draft['selfie_source'] ?? null) === 'camera';
@endphp

<div data-panel="3" class="{{ $step === 3 ? '' : 'hidden' }} space-y-3">
    <div id="selfie-server-errors" role="alert"
        class="hidden rounded-md border border-(--red-600) bg-(--white) p-3 text-sm text-(--red-600) dark:bg-(--gray-800)"></div>

    <section
        class="rounded-lg bg-(--white) px-2 py-4 shadow-sm ring-1 ring-(--gray-200) sm:px-4 dark:bg-(--gray-800) dark:ring-(--gray-700)">

        <input type="hidden" name="selfie_source" id="selfie-source" value="camera">
        <input id="selfie" name="selfie" type="file" accept="image/jpeg,image/png" class="hidden"
            data-error-message="Take a selfie using your camera." @required(!$hasSelfie)>

        {{-- Result / empty state (circle) --}}
        <div id="selfie-drop"
            class="relative mx-auto flex aspect-square w-64 items-center justify-center overflow-hidden rounded-full border-2 border-dashed border-(--gray-300) bg-(--gray-50) text-center sm:w-72 dark:border-(--gray-600) dark:bg-(--gray-900)">

            <div data-empty class="{{ $hasSelfie ? 'hidden' : 'flex' }} flex-col items-center px-8">
                <svg class="h-10 w-10 text-(--blue-600)" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="1.6" aria-hidden="true">
                    <circle cx="12" cy="9" r="3.5" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 20a7 7 0 0 1 14 0" />
                </svg>
                <span class="mt-2 text-sm font-semibold text-(--gray-900) dark:text-(--gray-50)">Live selfie</span>
                <span class="mt-1 text-xs text-(--gray-500) dark:text-(--gray-400)">Camera opens automatically</span>
                <button type="button" id="open-camera"
                    class="mt-3 inline-flex items-center justify-center rounded-md bg-(--blue-600) px-5 py-2.5 text-sm font-semibold text-(--white) transition hover:bg-(--blue-700) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-600)">
                    Take a selfie using your camera
                </button>
            </div>

            <div data-filled class="{{ $hasSelfie ? 'flex' : 'hidden' }} absolute inset-0">
                <img alt="Selfie preview" src="{{ $draftPreviewUrls['selfie'] ?? '' }}"
                    class="{{ $hasSelfie ? '' : 'hidden' }} h-full w-full -scale-x-100 object-cover">
                <span data-name class="sr-only">{{ $hasSelfie ? 'Saved selfie' : '' }}</span>

                <button type="button" id="retake-photo"
                    class="absolute inset-x-0 bottom-0 bg-black/60 py-3 text-sm font-semibold text-white transition hover:bg-black/75 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-300)">
                    Retake
                </button>
            </div>
        </div>

        {{-- Live camera (circle) --}}
        <div id="camera-box" class="hidden">
            <div id="face-guide"
                class="relative mx-auto aspect-square w-64 overflow-hidden rounded-full border-4 border-(--gray-300) bg-(--gray-900) transition-colors sm:w-72">
                <video id="camera-video" autoplay playsinline muted
                    class="h-full w-full -scale-x-100 object-cover"></video>
            </div>

            <p id="face-status" role="status" aria-live="polite"
                class="mt-3 text-center text-sm font-medium text-(--gray-600) dark:text-(--gray-300)"></p>

            <div class="mt-3 flex justify-center gap-2">
                <button type="button" id="retry-camera"
                    class="hidden items-center justify-center rounded-md border border-(--gray-300) bg-(--white) px-5 py-2.5 text-sm font-semibold text-(--gray-700) transition hover:bg-(--gray-50) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-300) sm:py-2 dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">Try
                    again</button>
                <button type="button" id="take-photo"
                    class="inline-flex items-center justify-center rounded-md bg-(--blue-600) px-5 py-2.5 text-sm font-semibold text-(--white) transition hover:bg-(--blue-700) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-600) sm:py-2">Take
                    photo</button>
            </div>
        </div>

        <p id="selfie-error" class="mt-2 text-center text-sm text-(--red-600)" role="alert"></p>
    </section>
</div>