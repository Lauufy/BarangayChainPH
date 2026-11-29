{{-- STEP 3: Selfie (camera capture with face check) --}}
<div data-panel="3" class="{{ $step === 3 ? '' : 'hidden' }} space-y-3">
    <div id="selfie-server-errors" role="alert"
        class="hidden rounded-md border border-(--red-600) bg-(--white) p-3 text-sm text-(--red-600) dark:bg-(--gray-800)"></div>

    <section
        class="rounded-lg bg-(--white) px-2 sm:px-4 py-4  shadow-sm ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">

        <input type="hidden" name="selfie_source" id="selfie-source" value="camera">

        <div class="mt-4">
            <div id="selfie-drop"
                class="relative flex min-h-56 flex-col items-center justify-center overflow-hidden rounded-lg border-2 border-dashed border-(--gray-300) bg-(--gray-50) p-4 text-center dark:border-(--gray-600) dark:bg-(--gray-900)">
                <input id="selfie" name="selfie" type="file" @required(blank($draft['selfie_path'] ?? null) || ($draft['selfie_source'] ?? null) !== 'camera')
                    accept="image/jpeg,image/png" data-error-message="Take a selfie using your camera." class="hidden">

                <div data-empty class="{{ !empty($draft['selfie_path']) && ($draft['selfie_source'] ?? null) === 'camera' ? 'hidden' : 'flex' }} flex-col items-center">
                    <span
                        class="flex h-12 w-12 items-center justify-center rounded-full bg-(--white) text-(--blue-600) shadow-sm ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.6" aria-hidden="true">
                            <circle cx="12" cy="9" r="3.5" />
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M5 20a7 7 0 0 1 14 0" />
                        </svg>
                    </span>
                    <span class="mt-3 text-sm font-semibold text-(--gray-900) dark:text-(--gray-50)">Take a selfie using
                        your camera</span>
                    <span class="mt-1 text-xs text-(--gray-500) dark:text-(--gray-400)">Position your face inside the
                        guide and take a live photo.</span>
                </div>

                <div data-filled
                    class="{{ !empty($draft['selfie_path']) && ($draft['selfie_source'] ?? null) === 'camera' ? 'flex' : 'hidden' }} w-full flex-col items-center">
                    <img alt="Selfie preview"
                        src="{{ $draftPreviewUrls['selfie'] ?? '' }}"
                        class="{{ !empty($draft['selfie_path']) && ($draft['selfie_source'] ?? null) === 'camera' ? '' : 'hidden' }} max-h-56 w-auto max-w-full rounded-md bg-(--white) object-contain ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">
                    <span data-name
                        class="mt-3 max-w-full truncate text-sm font-medium text-(--gray-900) dark:text-(--gray-50)">{{ !empty($draft['selfie_path']) && ($draft['selfie_source'] ?? null) === 'camera' ? 'Saved selfie' : '' }}</span>
                </div>
            </div>

            <div class="mt-3 flex justify-center">
                <button type="button" id="open-camera"
                    class="inline-flex items-center justify-center rounded-md bg-(--blue-600) px-5 py-2.5 text-sm font-semibold text-(--white) transition hover:bg-(--blue-700) focus-visible:ring-2 focus-visible:ring-(--blue-600) focus-visible:outline-none">
                    Open camera
                </button>
            </div>
            <div id="camera-box" class="hidden">
                <div class="relative mx-auto w-full max-w-md overflow-hidden rounded-lg bg-(--gray-900)">
                    <video id="camera-video" autoplay playsinline muted
                        class="aspect-4/3 w-full -scale-x-100 object-cover"></video>
                    <div class="pointer-events-none absolute inset-0 flex items-center justify-center"
                        aria-hidden="true">
                        <div id="face-guide"
                            class="h-3/4 w-2/5 rounded-[50%] border-2 border-dashed border-white/70 transition-colors">
                        </div>
                    </div>
                </div>
                <p id="face-status"
                    class="mt-3 text-center text-sm font-medium text-(--gray-600) dark:text-(--gray-300)"
                    role="status" aria-live="polite"></p>
                <div class="mt-3 flex justify-center">
                    <button type="button" id="take-photo"
                        class="inline-flex items-center justify-center rounded-md bg-(--blue-600) px-5 py-2.5 text-sm font-semibold text-(--white) transition hover:bg-(--blue-700) focus-visible:ring-2 focus-visible:ring-(--blue-600) focus-visible:outline-none sm:py-2">Take
                        photo</button>
                </div>
            </div>

            <p id="selfie-error" class="mt-1.5 text-sm text-(--red-600)" role="alert"></p>
        </div>
    </section>
</div>