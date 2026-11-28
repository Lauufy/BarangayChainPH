{{-- STEP 3: Selfie (upload or camera with face check) --}}
<div data-panel="3" class="{{ $step === 3 ? '' : 'hidden' }} space-y-3">
    <div id="selfie-server-errors" role="alert"
        class="hidden rounded-md border border-(--red-600) bg-(--white) p-3 text-sm text-(--red-600) dark:bg-(--gray-800)"></div>

    <section
        class="rounded-lg bg-(--white) px-2 sm:px-4 py-4  shadow-sm ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">

        <input type="hidden" name="selfie_source" id="selfie-source" value="{{ $draft['selfie_source'] ?? 'upload' }}">

        <div role="tablist" aria-label="Selfie method"
            class="mt-4 inline-flex rounded-lg bg-(--gray-100) p-1 text-sm font-semibold dark:bg-(--gray-900)">
            <button type="button" role="tab" id="open-camera" aria-selected="true"
                class="rounded-md px-4 py-2 shadow-sm transition">Scan face</button>
            <button type="button" role="tab" id="tab-upload" aria-selected="false"
                class="rounded-md px-4 py-2 transition">Upload photo</button>
        </div>

        <div class="mt-4">
            <label for="selfie" id="selfie-drop"
                class="group relative flex min-h-56 cursor-pointer flex-col items-center justify-center overflow-hidden rounded-lg border-2 border-dashed border-(--gray-300) bg-(--gray-50) p-4 text-center transition hover:border-(--blue-600) hover:bg-(--gray-100) focus-within:border-(--blue-600) focus-within:ring-2 focus-within:ring-[color-mix(in_srgb,var(--blue-600)_30%,transparent)] dark:border-(--gray-600) dark:bg-(--gray-900) dark:hover:bg-(--gray-700)">
                <input id="selfie" name="selfie" type="file" @required(blank($draft['selfie_path'] ?? null))
                    accept="image/jpeg,image/png" data-error-message="Take or upload a clear photo of your face." class="sr-only">

                <div data-empty class="{{ !empty($draft['selfie_path']) ? 'hidden' : 'flex' }} flex-col items-center">
                    <span
                        class="flex h-12 w-12 items-center justify-center rounded-full bg-(--white) text-(--blue-600) shadow-sm ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.6" aria-hidden="true">
                            <circle cx="12" cy="9" r="3.5" />
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M5 20a7 7 0 0 1 14 0" />
                        </svg>
                    </span>
                    <span class="mt-3 text-sm font-semibold text-(--gray-900) dark:text-(--gray-50)">Choose a selfie or
                        drop it here</span>
                    <span class="mt-1 text-xs text-(--gray-500) dark:text-(--gray-400)">JPG or PNG. Photos are shrunk
                        automatically.</span>
                </div>

                <div data-filled
                    class="{{ !empty($draft['selfie_path']) ? 'flex' : 'hidden' }} w-full flex-col items-center">
                    <img alt="Selfie preview"
                        src="{{ $draftPreviewUrls['selfie'] ?? '' }}"
                        class="{{ !empty($draft['selfie_path']) ? '' : 'hidden' }} max-h-56 w-auto max-w-full rounded-md bg-(--white) object-contain ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">
                    <span data-name
                        class="mt-3 max-w-full truncate text-sm font-medium text-(--gray-900) dark:text-(--gray-50)">{{ !empty($draft['selfie_path']) ? 'Saved selfie' : '' }}</span>
                    <span class="mt-0.5 text-xs font-semibold text-(--blue-700) underline dark:text-(--blue-300)">Replace
                        photo</span>
                </div>
            </label>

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