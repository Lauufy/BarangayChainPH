{{-- Digital BarangayChain PH ID. Front and back, flips with a click. Only for the citizen to view (no QR). --}}
<section aria-label="Digital BarangayChain PH ID"
    class="mx-auto flex min-h-[70vh] w-full max-w-2xl flex-col items-center justify-center gap-6 py-4">

    {{-- No transform while resting, so text stays sharp on phones. The flip is animated by the script below. --}}
    <div id="digital-id-card" data-flip-toggle data-flipped="false" class="grid w-full cursor-pointer sm:aspect-[1.586/1]">

        {{-- FRONT --}}
        <div data-face="front"
            class="border-(--blue-900)/15 bg-(--white) bg-linear-to-r from-(--blue-600)/30 via-(--celadon-500)/30 to-(--blue-600)/30 text-(--blue-900) relative flex min-h-72 flex-col justify-between gap-3 overflow-hidden rounded-2xl border p-4 shadow-lg [grid-area:1/1] sm:p-6">

            <div class="flex items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-2.5">
                    <img src="{{ asset('img/branding/barangaychain-lg1.png') }}" alt="BarangayChain PH logo"
                        class="ring-(--blue-900)/15 size-10 shrink-0 rounded-md bg-transparent object-contain p-1 ring-1 sm:size-12">
                    <div class="min-w-0 leading-tight">
                        <p class="text-(--blue-900)/70 text-[9px] uppercase tracking-widest">
                            Republic of the Philippines</p>
                        <p class="truncate text-sm font-bold uppercase tracking-wide sm:text-base">BarangayChain PH
                        </p>
                    </div>
                </div>
                <span
                    class="border-(--white)/50 bg-(--celadon-500)/30 text-(--blue-900) inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10px] font-semibold uppercase tracking-widest">
                    <span class="bg-(--blue-900) size-1.5 rounded-full"></span>
                    Digital ID
                </span>
            </div>

            <div class="flex min-h-0 flex-1 gap-4 sm:gap-6">
                {{-- Photo: about 42% of the card --}}
                <div class="relative min-h-44 w-[42%] shrink-0">
                    @if ($user->citizenProfile?->photo_path)
                        <img src="{{ route('citizen.profile.photo.show') }}?v={{ $user->citizenProfile->updated_at?->timestamp }}"
                            alt="Profile photo"
                            class="ring-(--white)/80 absolute inset-0 size-full rounded-md object-cover ring-2">
                    @elseif ($verification->selfie_path)
                        <img src="{{ route('citizen.identity-verification.file', ['verification' => $verification, 'type' => 'selfie']) }}"
                            alt="Verification selfie"
                            class="ring-(--white)/80 absolute inset-0 size-full rounded-md object-cover ring-2">
                    @else
                        <span
                            class="bg-(--white)/40 text-(--blue-900) ring-(--white)/80 absolute inset-0 flex items-center justify-center rounded-md text-5xl font-bold ring-2">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                    @endif
                    <span
                        class="bg-(--blue-900) text-(--white) ring-(--white) absolute -bottom-2 -right-2 grid size-7 place-items-center rounded-full ring-2">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                            aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                        </svg>
                    </span>
                </div>

                <div class="flex min-w-0 flex-1 flex-col justify-center">
                    <p class="text-(--blue-900)/70 text-[10px] uppercase tracking-widest">Full name</p>
                    <h2 class="wrap-break-word text-xl font-bold leading-tight sm:text-3xl">{{ $user->name }}</h2>

                    <p
                        class="border-(--white)/50 bg-(--celadon-500)/30 text-(--blue-900) mt-2 inline-flex w-fit items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                        </svg>
                        Verified Resident
                    </p>

                    <p class="text-(--blue-900)/70 mt-3 text-[10px] uppercase tracking-widest">Barangay</p>
                    <p class="text-xs font-medium sm:text-sm">Barangay San Luis, Antipolo City, Rizal</p>
                </div>
            </div>

            <div class="border-(--blue-900)/20 grid grid-cols-2 gap-3 border-t pt-2.5">
                <div class="min-w-0">
                    <p class="text-(--blue-900)/70 text-[10px] uppercase tracking-widest">{{ $verification->isInPerson() ? 'Resident ID' : 'ID type' }}</p>
                    <p class="wrap-break-word text-xs font-semibold">{{ $verification->isInPerson() ? $user->citizenProfile?->resident_number : $verification->document_type }}</p>
                </div>
                <div class="text-right">
                    <p class="text-(--blue-900)/70 text-[10px] uppercase tracking-widest">Verified on</p>
                    <p class="text-xs font-semibold">{{ $verification->reviewed_at?->format('M j, Y') ?? '—' }}</p>
                </div>
            </div>
        </div>

        {{-- BACK --}}
        <div data-face="back"
            class="border-(--blue-900)/15 bg-(--white) bg-linear-to-r from-(--blue-600)/30 via-(--celadon-500)/30 to-(--blue-600)/30 text-(--blue-900) relative hidden min-h-72 flex-col justify-between gap-3 overflow-hidden rounded-2xl border p-4 shadow-lg [grid-area:1/1] sm:p-6 [&:not(.hidden)]:flex">

            <div class="flex items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-2.5">
                    <img src="{{ asset('img/branding/barangaychain-lg1.png') }}" alt=""
                        class="ring-(--blue-900)/15 size-8 shrink-0 rounded-md bg-transparent object-contain p-1 ring-1">
                    <p class="truncate text-sm font-bold uppercase tracking-wide">Resident details</p>
                </div>
                <span
                    class="border-(--white)/50 bg-(--celadon-500)/50 text-(--blue-900) inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10px] font-semibold uppercase tracking-widest">
                    <span class="bg-(--blue-900) size-1.5 rounded-full"></span>
                    Verified
                </span>
            </div>

            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-xs sm:grid-cols-3 sm:text-sm">
                @foreach ([['Date of birth', $user->citizenProfile?->date_of_birth?->format('M j, Y')], ['Gender', $user->citizenProfile?->gender], ['Civil status', $user->citizenProfile?->civil_status], ['Nationality', $user->citizenProfile?->nationality], ['Place of birth', $user->citizenProfile?->place_of_birth], ['Mobile', $user->phone]] as [$label, $value])
                    <div class="min-w-0">
                        <dt class="text-(--blue-900)/70 text-[10px] uppercase tracking-widest">{{ $label }}</dt>
                        <dd class="wrap-break-word font-semibold">{{ $value ?: '—' }}</dd>
                    </div>
                @endforeach

                <div class="col-span-2 min-w-0 sm:col-span-3">
                    <dt class="text-(--blue-900)/70 text-[10px] uppercase tracking-widest">Registered address</dt>
                    <dd class="wrap-break-word font-semibold">{{ $user->citizenProfile?->full_address ?: '—' }}</dd>
                </div>
            </dl>

            <div class="border-(--blue-900)/20 flex items-end justify-between gap-3 border-t pt-2.5">
                <div class="min-w-0">
                    <p class="text-(--blue-900)/70 text-[10px] uppercase tracking-widest">Issuing authority</p>
                    <p class="text-xs font-semibold">BarangayChain PH</p>
                </div>
                <p class="text-(--blue-900)/70 hidden text-right text-[10px] uppercase tracking-widest sm:block">
                    Official Digital<br>Resident Identification</p>
            </div>
        </div>
    </div>

    {{-- Buttons, centered --}}
    <div class="flex w-full flex-col items-center justify-center gap-3 sm:flex-row">
        <button type="button" data-flip-toggle aria-pressed="false" aria-controls="digital-id-card"
            class="bg-(--blue-600) text-(--white) hover:bg-(--blue-700) focus-visible:ring-(--blue-300) dark:bg-(--celadon-500) dark:text-(--blue-900) dark:hover:bg-(--white) inline-flex w-full items-center justify-center gap-2 rounded-md px-5 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:w-auto">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M16.5 3.75 20.25 7.5l-3.75 3.75M20.25 7.5H8.25a4.5 4.5 0 0 0-4.5 4.5M7.5 20.25 3.75 16.5l3.75-3.75M3.75 16.5h12a4.5 4.5 0 0 0 4.5-4.5" />
            </svg>
            Flip card
        </button>

        <a href="{{ route('citizen.profile') }}"
            class="border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700) inline-flex w-full items-center justify-center gap-2 rounded-md border px-5 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:w-auto">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a48.4 48.4 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.8 48.8 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316ZM16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" />
            </svg>
            Change photo on your profile
        </a>
    </div>

    {{-- One listener on the document, so it keeps working when the layout refreshes the page content --}}
    <script @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
        if (!window.digitalIdFlipReady) {
            window.digitalIdFlipReady = true;
            document.addEventListener('click', (event) => {
                if (!event.target.closest('[data-flip-toggle]')) return;

                const card = document.getElementById('digital-id-card');
                if (!card || card.dataset.busy) return;

                const front = card.querySelector('[data-face="front"]');
                const back = card.querySelector('[data-face="back"]');
                const flipped = card.dataset.flipped !== 'true';

                // Show the other face
                const swap = () => {
                    card.dataset.flipped = String(flipped);
                    front.classList.toggle('hidden', flipped);
                    back.classList.toggle('hidden', !flipped);
                    document.querySelectorAll('button[data-flip-toggle]').forEach((button) =>
                        button.setAttribute('aria-pressed', String(flipped)));
                };

                if (!card.animate || matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    swap();
                    return;
                }

                // Turn edge-on, swap the face, turn back in. No 3D layer is kept while resting.
                const turn = (angle) => ({
                    transform: `perspective(1200px) rotateY(${angle}deg)`
                });
                card.dataset.busy = '1';

                const out = card.animate([turn(0), turn(90)], {
                    duration: 300,
                    easing: 'ease-in',
                    fill: 'forwards'
                });
                out.finished
                    .then(() => {
                        swap();
                        const back = card.animate([turn(-90), turn(0)], {
                            duration: 300,
                            easing: 'ease-out'
                        });
                        out.cancel();
                        return back.finished;
                    })
                    .finally(() => delete card.dataset.busy);
            });
        }
    </script>
</section>
