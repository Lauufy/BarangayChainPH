@extends('layouts.citizen')

@section('title', 'Citizen Dashboard')
@section('flush', true) {{-- tells layouts.citizen to skip its main padding --}}

@section('content')
    @php
        /* ------------------------------------------------------------------
         | Data
         * ----------------------------------------------------------------- */
        $user = auth()->user();
        $profile = $user->citizenProfile;
        $firstName = rtrim((string) str($user->name)->before(' '), '.'); // "Prof. Carlo" -> "Prof"
        $initials = strtoupper(
            str($user->name)->explode(' ')->take(2)->map(fn($w) => mb_substr($w, 0, 1))->implode(''),
        );
        $identity = $user->identityStatus();
        $verified = $identity === 'verified';

        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

        // Identity: [badge text, badge classes]
        [$statusText, $statusBadge] = match ($identity) {
            'verified' => ['Verified Citizen', 'bg-(--green-600) text-(--white)'],
            'pending' => ['Pending Review', 'bg-(--amber-500) text-(--gray-900)'],
            'rejected' => ['Action Required', 'bg-(--red-600) text-(--white)'],
            default => ['Unverified', 'bg-(--gray-600) text-(--white)'],
        };

        // Application status: [x-tables.badge variant, label]
        $applicationBadge = fn(string $status) => match ($status) {
            'approved' => ['success', 'Approved'],
            'rejected' => ['danger', 'Rejected'],
            'resubmission_required' => ['warning', 'Corrections required'],
            'processing' => ['info', 'Processing'],
            'cancelled' => ['neutral', 'Cancelled'],
            default => ['warning', 'Pending'],
        };

        $services = $services ?? [
            [
                'name' => 'Barangay Clearance',
                'description' =>
                    'Official clearance for local employment, business permits, police/NBI clearance, and other government transactions.',
                'requirements' => ['Valid Gov ID', 'Proof of San Luis Address'],
                'tag' => 'QR-verifiable',
            ],
            [
                'name' => 'Certificate of Residency',
                'description' =>
                    'Proof that you live in the barangay, used for school enrollment, job applications, and other government or private requirements.',
                'requirements' => ['Valid Gov ID', 'Utility Bill or Lease'],
                'tag' => 'QR-verifiable',
            ],
            [
                'name' => 'Certificate of Indigency',
                'description' =>
                    'Certifies that you or your family has limited income, used to apply for financial, medical, legal, or educational assistance programs.',
                'requirements' => ['Valid Gov ID', 'Purpose Details'],
                'tag' => 'Free of charge',
            ],
        ];

        // Profile details: [label, value]
        $details = [
            ['Mobile', $user->phone],
            ['Date of birth', $profile?->date_of_birth?->format('M j, Y')],
            ['Registered address', $profile?->full_address],
        ];
        $missing = collect($details)->filter(fn($row) => blank($row[1]))->count();

        // Account readiness steps: [title, text, done?, href]
        $steps = [
            [
                'Verify your identity',
                'Upload a valid government ID for verification.',
                $verified,
                route('citizen.identity-verification'),
            ],
            [
                'Complete your profile',
                'Add your phone number, birth date, and address.',
                $missing === 0,
                route('citizen.profile'),
            ],
            [
                'Request a service',
                'Select a certificate and submit your application.',
                false,
                route('citizen.services'),
            ],
        ];
        $ready = $verified && $missing === 0;
        $doneCount = (int) $verified + (int) ($missing === 0);

        $recentRequests = $recentRequests ?? collect();

        // Small right arrow icon
        $arrow = fn(string $class = 'h-4 w-4') => '<svg class="' .
            $class .
            '" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>';

        /* ------------------------------------------------------------------
         | Shared class strings
         * ----------------------------------------------------------------- */
        // Focus rings (page theme / always-dark sections)
        $focus =
            'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500)';
        $focusDark = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--celadon-500)';

        // Buttons and links
        $btnBase =
            'inline-flex min-h-11 items-center justify-center gap-2 rounded-sm px-5 py-2.5 text-sm transition hover:-translate-y-0.5 motion-reduce:hover:translate-y-0';
        $btn = "{$btnBase} {$focus} bg-(--blue-700) font-semibold text-(--off-white) shadow-xs hover:bg-(--celadon-500) hover:text-(--blue-850) dark:bg-(--celadon-500) dark:text-(--blue-850) dark:hover:bg-white";
        $btnDark = "{$btnBase} {$focusDark} bg-(--celadon-500) font-bold text-(--blue-850) shadow-md hover:bg-white";
        $btnGhost = "{$btnBase} {$focusDark} border border-white/25 bg-white/10 font-semibold text-(--off-white) backdrop-blur-sm hover:border-white/40 hover:bg-white/15";

        $linkBase =
            'inline-flex min-h-9 w-fit items-center gap-1.5 rounded-sm text-sm font-semibold underline underline-offset-4 transition-colors';
        $textLink = "{$linkBase} {$focus} text-(--blue-700) decoration-(--blue-700)/40 hover:text-(--blue-500) hover:decoration-current dark:text-(--celadon-500) dark:decoration-(--celadon-500)/40 dark:hover:text-white";
        $textLinkDark = "{$linkBase} {$focusDark} text-(--celadon-500) decoration-(--celadon-500)/40 hover:text-white hover:decoration-current";

        // Typography
        $muted = 'text-current/70';
        $eyebrow = 'text-xs font-bold uppercase tracking-widest text-(--blue-700) dark:text-(--celadon-500)';
        $eyebrowDark = 'text-xs font-bold uppercase tracking-widest text-(--celadon-500)';

        // Surfaces
        $card = 'rounded-sm border border-(--blue-700)/15 bg-white shadow-xs dark:border-white/10 dark:bg-(--blue-870)';
        $panelDark = 'rounded-sm border bg-(--blue-870)/85 p-6 shadow-xl backdrop-blur-md sm:p-7';
        $notice =
            'rounded-sm border border-(--amber-500)/50 bg-[color-mix(in_srgb,var(--amber-500)_14%,transparent)] p-4';
        $rowHover = 'transition-colors hover:bg-(--blue-700)/[0.04] dark:hover:bg-white/[0.04]';

        // Light section background
        $light =
            'bg-(--off-white) text-(--blue-700) dark:border-t dark:border-white/10 dark:bg-(--blue-850) dark:text-(--off-white)';
    @endphp

    <div class="min-w-0 overflow-x-clip">

        {{-- ========== Hero ========== --}}
        <section class="bg-(--blue-850) text-(--off-white) relative isolate overflow-hidden">
            <x-partials.blueprint base="bg-(--celadon-500)" src="{{ asset('img/photos/ynares-hall-front.jpg') }}"
                pos="object-center lg:object-right" class="absolute inset-0 -z-20" />
            <div aria-hidden="true"
                class="bg-linear-to-b from-(--blue-850) via-(--blue-850)/90 to-(--blue-850)/75 lg:bg-linear-to-r lg:from-(--blue-850) lg:via-(--blue-850)/85 lg:to-(--blue-850)/40 absolute inset-0 -z-10 lg:from-35% lg:via-60%">
            </div>

            <div class="mx-auto max-w-7xl px-5 py-12 sm:px-8 sm:py-16 lg:py-20">
                <div class="grid items-center gap-10 lg:grid-cols-[1.25fr_0.9fr] lg:gap-12">

                    {{-- Greeting and primary actions --}}
                    <div class="relative z-10 min-w-0">
                        <div
                            class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-xs backdrop-blur-sm">
                            <span
                                class="{{ $statusBadge }} rounded-full px-2 py-0.5 text-[11px] font-bold">{{ $statusText }}</span>
                            <span class="text-(--off-white)/80 font-medium">Barangay San Luis, Antipolo City</span>
                        </div>

                        <h1
                            class="mt-5 text-balance text-4xl font-bold leading-[1.08] tracking-tight sm:text-5xl xl:text-[3.5rem]">
                            {{ $greeting }}, <span class="text-(--celadon-500)">{{ $firstName }}.</span>
                        </h1>

                        <p class="text-(--off-white)/80 mt-4 max-w-xl text-base leading-7">
                            Request official barangay certificates online, track real-time processing status, and
                            download blockchain-verified digital clearances in one click.
                        </p>

                        <div class="mt-7 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                            <a href="{{ route('citizen.services') }}" class="{{ $btnDark }} w-full sm:w-auto">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2"
                                    viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                Request a Document
                            </a>
                            <a href="{{ route('citizen.applications') }}" class="{{ $btnGhost }} w-full sm:w-auto">
                                My Applications
                            </a>
                        </div>
                    </div>

                    {{-- Account readiness (or account standing when ready) --}}
                    <div class="relative z-10 min-w-0">
                        @unless ($ready)
                            <div id="getting-started" class="{{ $panelDark }} border-white/20">
                                <div class="flex items-center justify-between gap-4 border-b border-white/10 pb-4">
                                    <div>
                                        <p class="{{ $eyebrowDark }}">Account Readiness</p>
                                        <h2 class="mt-1 text-lg font-bold">Complete before you apply</h2>
                                    </div>
                                    <span
                                        class="text-(--celadon-500) rounded-full bg-white/10 px-3 py-1 text-xs font-bold tabular-nums">{{ $doneCount }}/2
                                        Done</span>
                                </div>

                                <ol class="mt-5 space-y-4">
                                    @foreach ($steps as [$name, $text, $done, $href])
                                        <li class="flex items-start gap-3.5">
                                            @if ($done)
                                                <span
                                                    class="bg-(--green-600) mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-white">
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor"
                                                        stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="M4.5 12.75l6 6 9-13.5" />
                                                    </svg>
                                                </span>
                                            @else
                                                <span
                                                    class="border-(--celadon-500)/60 bg-(--celadon-500)/10 text-(--celadon-500) mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-bold">{{ $loop->iteration }}</span>
                                            @endif

                                            <div class="min-w-0 flex-1">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <h3
                                                        class="{{ $done ? 'text-(--off-white)/60 line-through' : '' }} text-sm font-bold">
                                                        {{ $name }}</h3>
                                                    @unless ($done)
                                                        <a href="{{ $href }}" class="{{ $textLinkDark }} text-xs">Complete
                                                            {!! $arrow('h-3.5 w-3.5') !!}</a>
                                                    @endunless
                                                </div>
                                                <p class="text-(--off-white)/70 mt-0.5 text-xs leading-5">{{ $text }}
                                                </p>
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        @else
                            <div class="{{ $panelDark }} border-white/20">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="{{ $eyebrowDark }}">Account Standing</p>
                                        <h2 class="mt-1 text-lg font-bold">Digital Citizen ID Active</h2>
                                    </div>
                                    <span
                                        class="text-(--celadon-500) rounded-full bg-white/10 px-2.5 py-1 text-xs font-bold">100%</span>
                                </div>

                                <p class="text-(--off-white)/75 mt-3 text-xs leading-5">
                                    Your residency in <strong>Barangay San Luis</strong> is verified. You have instant
                                    access to online e-certificates and QR document validation.
                                </p>

                                <div class="mt-4 flex items-center justify-between gap-3 border-t border-white/10 pt-4">
                                    <a href="{{ route('citizen.documents') }}" class="{{ $textLinkDark }} text-xs">
                                        View Issued Documents {!! $arrow('h-3.5 w-3.5') !!}
                                    </a>
                                    {{-- TODO: replace # with your Show ID QR route --}}
                                    <a href="{{ route('citizen.identity-verification') }}"
                                        class="{{ $focusDark }} rounded-sm bg-white/10 px-2.5 py-1 text-xs font-semibold">Show
                                        Identity</a>
                                </div>
                            </div>
                        @endunless
                    </div>

                </div>
            </div>
        </section>

        {{-- ========== Main: left (requests + applications) / right (profile + help) ========== --}}
        <section class="{{ $light }}">
            <div class="mx-auto grid max-w-7xl gap-8 px-5 py-10 sm:px-8 sm:py-14 lg:grid-cols-[2.1fr_1fr]">

                {{-- ===== Left column ===== --}}
                <div class="flex min-w-0 flex-col gap-8">

                    {{-- Quick document request --}}
                    <div>
                        @unless ($verified)
                            <div
                                class="{{ $notice }} mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <p class="text-sm font-medium">Identity verification is required before submitting a
                                    certificate request.</p>
                                <a href="{{ route('citizen.identity-verification') }}"
                                    class="{{ $textLink }} shrink-0">Verify
                                    now</a>
                            </div>
                        @endunless

                        <div class="flex items-end justify-between gap-4">
                            <div>
                                <p class="{{ $eyebrow }}">Quick document request</p>
                                <p class="{{ $muted }} mt-1 text-xs">Select an e-service below to start an online
                                    request.</p>
                            </div>
                            <a href="{{ route('citizen.services') }}" class="{{ $textLink }} shrink-0">All
                                services</a>
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                            @foreach ($services as $service)
                                @php $requirements = data_get($service, 'requirements', []); @endphp
                                <a href="{{ route('citizen.services') }}"
                                    class="{{ $card }} {{ $focus }} hover:border-(--blue-700)/40 dark:hover:border-(--celadon-500)/50 group flex flex-col justify-between p-6 transition hover:-translate-y-0.5 motion-reduce:hover:translate-y-0">
                                    <div>
                                        <div class="flex items-center justify-between gap-2">
                                            <span
                                                class="text-(--blue-700) dark:text-(--celadon-500) font-mono text-xs font-bold">{{ sprintf('%02d', $loop->iteration) }}</span>
                                            <span
                                                class="bg-(--blue-700)/10 text-(--blue-700) dark:bg-(--celadon-500)/15 dark:text-(--celadon-500) rounded-full px-2.5 py-0.5 text-[11px] font-semibold">{{ data_get($service, 'tag', 'QR-verifiable') }}</span>
                                        </div>
                                        <h3 class="mt-4 text-xl font-bold leading-snug">{{ data_get($service, 'name') }}
                                        </h3>
                                        <p class="{{ $muted }} mt-2 text-sm leading-6">
                                            {{ data_get($service, 'description') }}</p>
                                    </div>

                                    <div class="border-(--blue-700)/10 mt-5 border-t pt-4 dark:border-white/10">
                                        @if (is_array($requirements) && $requirements)
                                            <p class="{{ $muted }} mb-3 text-xs leading-5">
                                                <strong class="font-semibold text-current">Needed:</strong>
                                                {{ implode(' + ', $requirements) }}
                                            </p>
                                        @endif
                                        <span
                                            class="text-(--blue-700) dark:text-(--celadon-500) inline-flex items-center gap-1.5 text-sm font-bold transition-transform group-hover:translate-x-1 motion-reduce:group-hover:translate-x-0">
                                            Request online {!! $arrow('h-4 w-4') !!}
                                        </span>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>

                    {{-- Recent applications --}}
                    <div class="{{ $card }} flex flex-1 flex-col overflow-hidden">
                        <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                            <div>
                                <h2 class="flex items-center gap-2 text-lg font-bold">
                                    Recent Applications
                                    <span
                                        class="bg-(--blue-700)/10 rounded-full px-2 py-0.5 text-xs font-semibold dark:bg-white/10">{{ $recentRequests->count() }}</span>
                                </h2>
                                <p class="{{ $muted }} mt-1 text-xs">Open an application to see its status and
                                    details.</p>
                            </div>

                            @if ($recentRequests->isNotEmpty())
                                <div class="border-(--blue-700)/25 inline-flex overflow-hidden rounded-sm border text-sm font-semibold dark:border-white/20"
                                    role="group" aria-label="Filter applications">
                                    <button type="button" data-app-tab="all" aria-pressed="true"
                                        class="{{ $focus }} bg-(--blue-700) text-(--off-white) dark:bg-(--celadon-500) dark:text-(--blue-850) px-4 py-1.5 transition-colors">All</button>
                                    <button type="button" data-app-tab="approved" aria-pressed="false"
                                        class="{{ $focus }} hover:bg-(--blue-700)/10 px-4 py-1.5 transition-colors dark:hover:bg-white/10">Approved</button>
                                </div>
                            @endif
                        </div>

                        @if ($recentRequests->isNotEmpty())
                            <label for="app-search" class="sr-only">Search applications</label>
                            <input id="app-search" type="search" autocomplete="off"
                                placeholder="Filter by document name or reference number..."
                                class="{{ $focus }} border-(--blue-700)/10 w-full border-y bg-transparent px-5 py-3 text-sm dark:border-white/10">
                        @endif

                        {{-- Fixed height: rows scroll inside, so the card never changes size --}}
                        <div id="app-table" class="mt-2 h-0 min-h-80 flex-1 overflow-y-auto overscroll-contain px-3 pb-3">
                            <x-tables.table :heads="[
                                'Reference',
                                'Document',
                                'Status',
                                'Submitted',
                                ['label' => 'Actions', 'align' => 'center'],
                            ]" :empty="$recentRequests->isEmpty()" :message="$recentRequests->isEmpty()
                                ? 'No applications yet. Request a document to get started.'
                                : 'No matching applications.'" :hint="$recentRequests->isEmpty() ? '' : 'Try changing your search or filters.'">
                                @foreach ($recentRequests as $application)
                                    @php [$variant, $label] = $applicationBadge($application->status); @endphp
                                    <x-tables.row :reference="$application->reference_number" :person="$application->applicant_name" :note="$application->purpose">
                                        <td data-reference
                                            class="whitespace-nowrap font-semibold text-slate-900 dark:text-slate-100">
                                            {{ $application->reference_number }}
                                        </td>
                                        <td data-title class="text-slate-600 dark:text-slate-300">
                                            {{ $application->serviceTitle() }}</td>

                                        <x-tables.detail label="Status" data-status="{{ $application->status }}">
                                            <x-tables.badge :variant="$variant">{{ $label }}</x-tables.badge>
                                        </x-tables.detail>

                                        <x-tables.detail data-date label="Submitted"
                                            class="whitespace-nowrap text-slate-600 dark:text-slate-300">
                                            {{ $application->created_at->format('M j, Y') }}
                                        </x-tables.detail>

                                        <x-tables.detail side="full" class="text-center">
                                            <x-tables.action label="View" icon="file-search" :href="route('citizen.applications.show', $application)" />
                                        </x-tables.detail>
                                    </x-tables.row>
                                @endforeach
                            </x-tables.table>
                        </div>
                    </div>

                </div>

                {{-- ===== Right column ===== --}}
                <aside class="min-w-0 space-y-6">

                    {{-- Profile --}}
                    <div id="profile" class="{{ $card }} p-5">
                        <div class="flex items-center gap-3">
                            <span
                                class="bg-(--blue-850) text-(--off-white) grid size-12 shrink-0 place-items-center rounded-sm text-sm font-bold">{{ $initials }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-bold">{{ $user->name }}</p>
                                <p class="text-(--green-600) dark:text-(--celadon-500) text-xs font-semibold">
                                    {{ $verified ? 'Verified Resident' : $statusText }}</p>
                            </div>
                            <a href="{{ route('citizen.profile') }}"
                                class="{{ $focus }} bg-(--blue-700)/10 hover:bg-(--blue-700)/15 rounded-full px-3 py-1.5 text-xs font-semibold transition-colors dark:bg-white/10 dark:hover:bg-white/15">Edit
                                Profile</a>
                        </div>

                        <dl class="border-(--blue-700)/10 mt-4 space-y-3 border-t pt-4 dark:border-white/10">
                            @foreach ($details as [$name, $value])
                                <div class="flex items-start justify-between gap-4 text-sm">
                                    <dt class="{{ $muted }} shrink-0 text-xs">{{ $name }}</dt>
                                    <dd class="wrap-break-word min-w-0 text-right font-semibold">
                                        @if ($value)
                                            {{ $value }}
                                        @else
                                            <a href="{{ route('citizen.profile') }}"
                                                class="{{ $textLink }} text-xs">+ Add {{ str($name)->lower() }}</a>
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>

                    {{-- Is your document genuine? --}}
                    {{-- [title, text, href, icon path] -- TODO: replace # with your Scan page route --}}
                    <div class="{{ $card }} p-5">
                        <p class="{{ $eyebrow }}">Is your document genuine?</p>
                        <p class="{{ $muted }} mt-2 text-xs leading-5">
                            Confirm that we issued it and that nothing has been changed since. It takes a few seconds and
                            needs no
                            account.
                        </p>

                        <div class="mt-4 space-y-2.5">
                            @foreach ([['Verify a document', 'Upload the file you received', url('/verify'), 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z'], ['Scan a QR code', 'Scan the QR printed on it', '#', 'M7.5 3.75H6A2.25 2.25 0 003.75 6v1.5M16.5 3.75H18A2.25 2.25 0 0120.25 6v1.5m0 9V18A2.25 2.25 0 0118 20.25h-1.5m-9 0H6A2.25 2.25 0 013.75 18v-1.5M15 12a3 3 0 11-6 0 3 3 0 016 0z']] as [$title, $text, $href, $icon])
                                <a href="{{ $href }}"
                                    class="{{ $card }} {{ $rowHover }} {{ $focus }} group flex items-center gap-3 p-3">
                                    <span
                                        class="bg-(--blue-700)/10 text-(--blue-700) dark:bg-(--celadon-500)/15 dark:text-(--celadon-500) grid size-9 shrink-0 place-items-center rounded-sm">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.75"
                                            viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="{{ $icon }}" />
                                        </svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-bold">{{ $title }}</span>
                                        <span
                                            class="{{ $muted }} block truncate text-xs">{{ $text }}</span>
                                    </span>
                                    {!! $arrow(
                                        'h-4 w-4 shrink-0 opacity-50 transition-transform group-hover:translate-x-0.5 group-hover:opacity-100',
                                    ) !!}
                                </a>
                            @endforeach
                        </div>
                    </div>

                    {{-- Citizen help & verification --}}
                    <div id="help" class="{{ $card }} p-5">
                        <p class="{{ $eyebrow }}">Citizen help &amp; verification</p>

                        <div class="mt-4 space-y-2.5">
                            @foreach ([['Permits & Clearances', 'Apply, track a request, or renew.'], ['Certificates', 'How to request, save, or correct one.'], ['Verification & QR', 'Scan a QR and read the result.'], ['Account & Identity', 'Set up, verify, and manage your profile.']] as [$title, $text])
                                <a href="{{ route('citizen.help.index') }}"
                                    class="{{ $card }} {{ $rowHover }} {{ $focus }} group flex items-center gap-3 p-3">
                                    <span
                                        class="bg-(--blue-700)/10 text-(--blue-700) dark:bg-(--celadon-500)/15 dark:text-(--celadon-500) grid size-9 shrink-0 place-items-center rounded-sm">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.75"
                                            viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                        </svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-bold">{{ $title }}</span>
                                        <span
                                            class="{{ $muted }} block truncate text-xs">{{ $text }}</span>
                                    </span>
                                    {!! $arrow(
                                        'h-4 w-4 shrink-0 opacity-50 transition-transform group-hover:translate-x-0.5 group-hover:opacity-100',
                                    ) !!}
                                </a>
                            @endforeach
                        </div>

                        <div
                            class="border-(--blue-700)/10 mt-4 flex items-center justify-between gap-3 border-t pt-4 text-xs dark:border-white/10">
                            <span class="{{ $muted }}">24/7 Barangay Rescue</span>
                            <a href="tel:88555245"
                                class="{{ $focus }} rounded-sm font-mono font-semibold hover:underline">8-8555-245</a>
                        </div>
                    </div>

                </aside>

            </div>
        </section>
    </div>

    <script src="https://www.tuqlas.com/chatbot.js" data-key="tq_live_b008f3e486ad59592451ce7d324b4c54c94ccd3a"
        data-api="https://www.tuqlas.com" defer></script>

    <script>
        (function() {
            const activeCls = ['bg-(--blue-700)', 'text-(--off-white)', 'dark:bg-(--celadon-500)',
                'dark:text-(--blue-850)'
            ];
            const idleCls = ['hover:bg-(--blue-700)/10', 'dark:hover:bg-white/10'];

            // Shows the rows that match the active tab and the search text.
            function filterRows() {
                const tab = document.querySelector('[data-app-tab][aria-pressed="true"]')?.dataset.appTab || 'all';
                const text = (document.getElementById('app-search')?.value || '').toLowerCase();
                let shown = 0;

                document.querySelectorAll('#app-table [data-status]').forEach(function(cell) {
                    const row = cell.closest('tr');
                    const show = (tab === 'all' || cell.dataset.status === tab) &&
                        row.textContent.toLowerCase().includes(text);
                    row.style.display = show ? '' : 'none';
                    if (show) shown++;
                });

                // The table component's own "no records" row
                const none = document.querySelector('#app-table [data-search-empty]');
                if (none) none.style.display = shown ? 'none' : '';
            }

            // Delegated listeners, so they survive the layout's 5-second content refresh.
            document.addEventListener('click', function(event) {
                const btn = event.target.closest('[data-app-tab]');
                if (!btn) return;

                document.querySelectorAll('[data-app-tab]').forEach(function(b) {
                    const active = b === btn;
                    b.setAttribute('aria-pressed', active);
                    activeCls.forEach(function(c) {
                        b.classList.toggle(c, active);
                    });
                    idleCls.forEach(function(c) {
                        b.classList.toggle(c, !active);
                    });
                });
                filterRows();
            });

            document.addEventListener('input', function(event) {
                if (event.target.id === 'app-search') filterRows();
            });
        })();
    </script>
@endsection
