{{-- Pending state: read-only summary of the submitted verification.
     Included from citizen/identity-verifications/index. Expects $verification. --}}
<div class="overflow-hidden rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--blue-870)">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-(--gray-100) px-3 py-3.5 sm:gap-3 sm:px-6 sm:py-4 dark:border-(--gray-700)">
        <div>
            <h2 class="text-base font-bold tracking-tight text-(--blue-900) sm:text-lg dark:text-(--blue-300)">Your submission</h2>
            <p class="mt-0.5 text-xs text-(--gray-600) sm:text-sm dark:text-(--gray-300)">Review the details of your submitted ID.</p>
        </div>

        <span data-tone="amber"
            class="group/pill inline-flex items-center gap-1.5 rounded border border-transparent bg-amber-50 px-2.5 py-1.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-200 sm:gap-2 sm:px-4 sm:py-2 sm:text-sm dark:bg-amber-900/30 dark:text-amber-300 dark:ring-amber-800">
            <span class="h-2 w-2 rounded-full bg-amber-500" aria-hidden="true"></span>
            Pending 
        </span>
    </div>

    {{-- Status stepper --}}
    <nav aria-label="Verification progress" class="border-b border-(--gray-100) px-2 py-4 sm:px-8 sm:py-6 dark:border-(--gray-700)">
        <ol class="flex items-start">

            {{-- Step 1: Submitted (done) --}}
            <li data-state="done"
                class="group/step relative flex flex-1 flex-col items-center text-center text-(--gray-900) dark:text-(--gray-50)">
                <span class="absolute left-1/2 top-3 z-0 h-0.5 w-full bg-(--gray-200) sm:top-4 dark:bg-(--gray-700)" aria-hidden="true"></span>
                <span class="absolute left-1/2 top-3 z-0 h-0.5 w-full bg-green-500 sm:top-4" aria-hidden="true"></span>

                <span class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full bg-green-500 text-xs font-bold text-white sm:h-8 sm:w-8 sm:text-sm">
                    <svg class="h-3 w-3 sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                </span>

                <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">Submitted</p>
                <p class="hidden text-[10px] font-normal text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">ID received</p>
            </li>

            {{-- Step 2: Under review (current) --}}
            <li data-state="current" aria-current="step"
                class="group/step relative flex flex-1 flex-col items-center text-center text-(--gray-900) dark:text-(--gray-50)">
                <span class="absolute left-1/2 top-3 z-0 h-0.5 w-full bg-(--gray-200) sm:top-4 dark:bg-(--gray-700)" aria-hidden="true"></span>

                <span class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full border-2 border-blue-600 bg-blue-600 text-xs font-bold text-white ring-2 ring-blue-200 sm:h-8 sm:w-8 sm:text-sm sm:ring-4 dark:ring-blue-900">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-400 opacity-40" aria-hidden="true"></span>
                    <span class="relative block h-1.5 w-1.5 rounded-full bg-white sm:h-2.5 sm:w-2.5"></span>
                </span>

                <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">Under review</p>
                <p class="hidden text-[10px] font-normal text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">Barangay is checking</p>
            </li>

            {{-- Step 3: Decision (upcoming) --}}
            <li data-state="upcoming"
                class="group/step relative flex flex-1 flex-col items-center text-center text-(--gray-500) dark:text-(--gray-400)">
                <span class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full border-2 border-(--gray-300) bg-(--white) text-xs font-bold text-(--gray-400) sm:h-8 sm:w-8 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-800)">3</span>

                <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">Decision</p>
                <p class="hidden text-[10px] font-normal text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">Verified or rejected</p>
            </li>
        </ol>
    </nav>

    {{-- Details --}}
    <dl class="px-3 sm:grid sm:grid-cols-2 sm:gap-x-6 sm:px-6 sm:py-3">
        <div class="flex items-center justify-between gap-4 border-b border-(--gray-100) py-3 sm:flex-col sm:items-start dark:border-(--gray-700)">
            <dt class="text-xs text-(--gray-500) sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider dark:text-(--gray-400)">ID type</dt>
            <dd class="text-right text-xs font-semibold text-(--gray-900) sm:mt-1 sm:text-left sm:text-sm dark:text-(--gray-50)">
                <span class="inline-block rounded-sm border border-(--gray-300) px-2 py-0.5 text-xs font-medium dark:border-(--gray-600)">{{ $verification->document_type }}</span>
            </dd>
        </div>

        <div class="flex items-center justify-between gap-4 border-b border-(--gray-100) py-3 sm:flex-col sm:items-start dark:border-(--gray-700)">
            <dt class="text-xs text-(--gray-500) sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider dark:text-(--gray-400)">Date submitted</dt>
            <dd class="text-right font-mono text-xs text-(--gray-900) sm:mt-1 sm:text-left dark:text-(--gray-50)">
                {{ $verification->submitted_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
            </dd>
        </div>
    </dl>

    {{-- Actions --}}
    <div class="flex flex-wrap justify-end gap-2 border-t border-(--gray-100) px-3 py-3.5 sm:gap-3 sm:px-6 sm:py-4 dark:border-(--gray-700)">
        <a href="{{ route('citizen.identity-verification.file', ['verification' => $verification, 'type' => 'document']) }}"
            target="_blank" rel="noopener"
            class="inline-flex w-full items-center justify-center gap-1.5 rounded border border-(--gray-300) bg-(--white) px-2.5 py-1.5 text-xs font-semibold text-(--gray-700) transition hover:bg-(--gray-50) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-300) sm:w-auto sm:gap-2 sm:px-4 sm:py-2 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">
            View {{ config('identity_documents')[$verification->document_type]['front_label'] ?? 'front of ID' }}
        </a>

        @if ((config('identity_documents')[$verification->document_type]['has_back'] ?? false) && $verification->document_back_key)
            <a href="{{ route('citizen.identity-verification.file', ['verification' => $verification, 'type' => 'document_back']) }}"
                target="_blank" rel="noopener"
                class="inline-flex w-full items-center justify-center gap-1.5 rounded border border-(--gray-300) bg-(--white) px-2.5 py-1.5 text-xs font-semibold text-(--gray-700) transition hover:bg-(--gray-50) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-300) sm:w-auto sm:gap-2 sm:px-4 sm:py-2 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">
                View back of ID
            </a>
        @endif
    </div>
</div>