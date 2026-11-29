@extends('layouts.citizen')

@section('title', 'Review Application')
@section('back_url', route('citizen.applications'))
@section('back_title', 'My Applications')

@section('content')
    @php
        $status = $application->status;

        // Status pill
        $tones = [
            'pending' => ['bg-amber-50 text-amber-800 ring-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:ring-amber-800', 'bg-amber-500'],
            'processing' => ['bg-blue-50 text-blue-800 ring-blue-200 dark:bg-blue-900/30 dark:text-blue-300 dark:ring-blue-800', 'bg-blue-500'],
            'approved' => ['bg-green-50 text-green-800 ring-green-200 dark:bg-green-900/30 dark:text-green-300 dark:ring-green-800', 'bg-green-500'],
            'rejected' => ['bg-red-50 text-red-800 ring-red-200 dark:bg-red-900/30 dark:text-red-300 dark:ring-red-800', 'bg-red-500'],
            'cancelled' => ['bg-slate-100 text-slate-700 ring-slate-200 dark:bg-slate-700 dark:text-slate-200 dark:ring-slate-600', 'bg-slate-400'],
        ];
        $tones['resubmission_required'] = $tones['pending'];
        [$pill, $dot] = $tones[$status] ?? $tones['cancelled'];

        /*
         * Stepper
         * States: done | current | error | cancelled | upcoming
         * Optional: pass $blockchainConfirmed (bool) from the controller.
         */
        $confirmed = (bool) ($blockchainConfirmed ?? false);
        $isApproved = $status === 'approved';
        $isRejected = $status === 'rejected';
        $isCancelled = $status === 'cancelled';
        $needsResubmit = $status === 'resubmission_required';

        $decisionLabel = $isRejected ? 'Rejected' : ($isCancelled ? 'Cancelled' : 'Approved');

        $steps = [
            [
                'label' => 'Submitted',
                'hint' => 'Request received',
                'state' => $status === 'pending' ? 'current' : 'done',
            ],
            [
                'label' => $needsResubmit ? 'Resubmit needed' : 'Processing',
                'hint' => $needsResubmit ? 'Update the requested items' : 'Barangay is reviewing',
                'state' => match ($status) {
                    'pending' => 'upcoming',
                    'resubmission_required' => 'warning',
                    'processing' => 'current',
                    'cancelled' => 'cancelled',
                    default => 'done',
                },
            ],
            [
                'label' => $decisionLabel,
                'hint' => $isRejected ? 'See the reason below' : ($isCancelled ? 'Request cancelled' : 'Decision made'),
                'state' => match (true) {
                    $isApproved => 'done',
                    $isRejected => 'error',
                    $isCancelled => 'cancelled',
                    default => 'upcoming',
                },
            ],
        ];

        // Blockchain step only applies to the approved path
        if (! $isRejected && ! $isCancelled) {
            $steps[] = [
                'label' => 'Authenticated',
                'hint' => 'PDF ready to download',
                'state' => $confirmed ? 'done' : ($isApproved ? 'current' : 'upcoming'),
            ];
        }

        $stepStyles = [
            'done' => ['bg-green-500 text-white', 'bg-green-500'],
            'current' => ['bg-blue-600 text-white ring-2 ring-blue-200 sm:ring-4 dark:ring-blue-900', 'bg-(--gray-200) dark:bg-(--gray-700)'],
            'warning' => ['bg-amber-500 text-white ring-2 ring-amber-200 sm:ring-4 dark:ring-amber-900', 'bg-(--gray-200) dark:bg-(--gray-700)'],
            'error' => ['bg-red-500 text-white', 'bg-red-500'],
            'cancelled' => ['bg-slate-400 text-white', 'bg-slate-300 dark:bg-slate-600'],
            'upcoming' => ['border-2 border-(--gray-300) bg-(--white) text-(--gray-400) dark:border-(--gray-600) dark:bg-(--gray-800)', 'bg-(--gray-200) dark:bg-(--gray-700)'],
        ];

        // Details
        $details = [
            'Full name' => $application->applicant_name,
            'Age' => $application->age,
            'Issuing office' => $application->issuing_office ?? null,
            'Address' => $application->address,
            'Cancellation reason' => $application->cancellation_reason,
        ];

        // Shared look
        $card = 'rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--gray-800)';
        $title = 'text-(--gray-900) dark:text-(--gray-50)';
        $muted = 'text-(--gray-500) dark:text-(--gray-400)';
        $label = 'text-[11px] font-semibold uppercase tracking-wider ' . $muted;
        $box = 'inline-flex items-center gap-1.5 rounded border px-2.5 py-1.5 text-xs font-semibold sm:gap-2 sm:px-4 sm:py-2 sm:text-sm';
    @endphp

    <div class="space-y-4 sm:space-y-6">
        {{-- Header --}}
        <header class="hidden space-y-2 sm:block">
            <nav class="flex items-center gap-1.5 text-[11px] sm:gap-2 sm:text-xs {{ $muted }}" aria-label="Breadcrumb">
                <a href="{{ route('citizen.applications') }}" class="hover:text-(--blue-700) dark:hover:text-(--blue-300)">Applications</a>
                <span aria-hidden="true">›</span>
                <span class="font-semibold text-(--blue-700) dark:text-(--blue-300)">Review</span>
            </nav>

            <div class="flex flex-wrap items-center justify-between gap-2 sm:gap-3">
                <div>
                    <h1 class="text-lg font-bold tracking-tight text-(--blue-900) sm:text-2xl md:text-3xl dark:text-(--blue-300)">
                        {{ $documentTitle ?? 'Certificate of indigency' }}
                    </h1>
                    <p class="mt-0.5 text-xs text-(--gray-600) sm:mt-1 sm:text-sm dark:text-(--gray-300)">Review the details of your submitted application.</p>
                </div>

                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                    <span class="{{ $box }} border-transparent capitalize ring-1 {{ $pill }}">
                        <span class="h-2 w-2 rounded-full {{ $dot }}" aria-hidden="true"></span>
                        {{ str_replace('_', ' ', $status) }}
                    </span>

                    @if ($status === 'resubmission_required')
                        <a class="{{ $box }} bg-blue-800 text-white" href="{{ route('citizen.resubmissions.edit', $application) }}">Resubmit</a>
                    @endif
                    <a href="{{ route('citizen.applications') }}"
                        class="{{ $box }} border-(--gray-300) bg-(--white) text-(--gray-700) transition hover:bg-(--gray-50) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">Back</a>
                </div>
            </div>
        </header>

        {{-- Status stepper --}}
        <div class="{{ $card }} overflow-hidden">
        <nav aria-label="Application progress" class="border-b border-(--gray-100) px-2 py-4 sm:px-8 sm:py-6 dark:border-(--gray-700)">
            <ol class="flex items-start">
                @foreach ($steps as $i => $step)
                    @php
                        [$circle, $lineColor] = $stepStyles[$step['state']];
                        $isLast = $loop->last;
                        // Connector after this step is "filled" only when this step is finished
                        $lineFill = in_array($step['state'], ['done', 'error'], true)
                            ? $lineColor
                            : $stepStyles['upcoming'][1];
                    @endphp

                    <li class="relative flex flex-1 flex-col items-center text-center"
                        @if (in_array($step['state'], ['current', 'warning'], true)) aria-current="step" @endif>

                        {{-- connector to next step --}}
                        @unless ($isLast)
                            <span class="absolute left-1/2 top-3 -z-0 h-0.5 sm:top-4 w-full {{ $lineFill }}" aria-hidden="true"></span>
                        @endunless

                        {{-- circle --}}
                        <span class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold sm:h-8 sm:w-8 sm:text-sm {{ $circle }}">
                            @if ($step['state'] === 'done')
                                <svg class="h-3 w-3 sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                            @elseif ($step['state'] === 'error' || $step['state'] === 'cancelled')
                                <svg class="h-3 w-3 sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
                            @elseif ($step['state'] === 'warning')
                                <svg class="h-3 w-3 sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 6v8M12 18h.01" /></svg>
                            @elseif ($step['state'] === 'current')
                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-400 opacity-40" aria-hidden="true"></span>
                                <span class="relative h-1.5 w-1.5 rounded-full bg-white sm:h-2.5 sm:w-2.5"></span>
                            @else
                                {{ $i + 1 }}
                            @endif
                        </span>

                        {{-- text --}}
                        <p class="mt-2 px-0.5 text-[10px] font-semibold sm:mt-2 leading-tight sm:text-xs md:text-sm
                            @if ($step['state'] === 'error') text-red-700 dark:text-red-400
                            @elseif ($step['state'] === 'warning') text-amber-700 dark:text-amber-400
                            @elseif ($step['state'] === 'upcoming' || $step['state'] === 'cancelled') text-(--gray-500) dark:text-(--gray-400)
                            @else text-(--gray-900) dark:text-(--gray-50) @endif">
                            {{ $step['label'] }}
                        </p>
                        @if (! empty($step['hint']))
                            <p class="hidden text-[10px] text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">{{ $step['hint'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>

        {{-- Resubmission banner (shown on every screen size) --}}
        @if ($needsResubmit)
            <div class="m-3 flex flex-wrap items-center justify-between gap-3 rounded-md bg-amber-50 px-3 py-3 text-amber-950 ring-1 ring-amber-200 sm:m-5 sm:gap-4 sm:rounded-lg sm:px-5 sm:py-4 dark:bg-amber-950/40 dark:text-amber-100 dark:ring-amber-800">
                <div class="flex items-center gap-2 sm:gap-3">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded bg-amber-500 text-white sm:h-9 sm:w-9 sm:rounded-md">
                        <svg class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 6v8M12 18h.01" /></svg>
                    </span>
                    <div>
                        <p class="text-xs font-bold sm:text-sm">Action needed: update your application</p>
                        <p class="text-[11px] leading-4 opacity-80 sm:text-xs">The barangay asked for corrections. Update the requested items and send it back for review.</p>
                    </div>
                </div>

                <a href="{{ route('citizen.resubmissions.edit', $application) }}"
                    class="inline-flex w-full items-center justify-center gap-2 rounded bg-blue-800 px-3 py-1.5 text-xs font-bold text-white hover:bg-blue-900 sm:w-auto sm:px-4 sm:py-2 sm:text-sm">
                    Resubmit <span aria-hidden="true">→</span>
                </a>
            </div>
        @endif

        {{-- Approved banner --}}
        @if ($isApproved)
            <div class="m-3 flex flex-wrap items-center justify-between gap-3 rounded-md bg-(--blue-900) px-3 py-3 text-white sm:m-5 sm:gap-4 sm:rounded-lg sm:px-5 sm:py-4">
                <div class="flex items-center gap-2 sm:gap-3">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded bg-white/10 sm:h-9 sm:w-9 sm:rounded-md">
                        <svg class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                    </span>
                    <div>
                        <p class="flex flex-wrap items-center gap-1.5 text-xs font-bold sm:gap-2 sm:text-sm">
                            Your {{ $documentTitle ?? 'certificate' }} PDF is {{ $confirmed ? 'ready' : 'being prepared' }}
                            @if ($confirmed)
                                <span class="rounded-sm border border-green-400/60 bg-green-400/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-green-300">Blockchain confirmed</span>
                            @endif
                        </p>
                        <p class="text-[11px] leading-4 text-white/70 sm:text-xs">
                            @if ($confirmed)
                                Your request was approved. Your verifiable PDF certificate is now available on the Documents page.
                            @else
                                Your request was approved. Your PDF will be available after blockchain confirmation.
                            @endif
                        </p>
                    </div>
                </div>

                @if ($confirmed)
                    <a href="{{ route('citizen.documents') }}"
                        class="inline-flex w-full items-center justify-center gap-2 rounded bg-yellow-400 px-3 py-1.5 text-xs font-bold sm:w-auto sm:px-4 sm:py-2 sm:text-sm text-(--gray-900) hover:bg-yellow-300">
                        View on Documents Page <span aria-hidden="true">→</span>
                    </a>
                @endif
            </div>
        @endif

        {{-- Main grid --}}
        <div class="grid lg:grid-cols-5">
            {{-- Details --}}
            <section class="lg:col-span-3">
                <div class="border-b border-(--gray-100) px-3 py-4 sm:px-6 sm:py-4 dark:border-(--gray-700)">
                    <div class="flex items-start justify-between gap-4">
                        <p class="{{ $label }}">Reference number</p>
                        <div class="text-right">
                            <p class="{{ $label }} hidden sm:block">Date submitted</p>
                            <p class="{{ $title }} font-mono text-xs sm:mt-1">
                                {{ $application->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                            </p>
                        </div>
                    </div>

                    {{-- Reference: boxed on phones, inline on larger screens --}}
                    <div class="mt-3 flex items-center justify-between gap-2 rounded-md border border-(--gray-200) px-3 py-2.5 sm:-mt-4 sm:justify-start sm:border-0 sm:p-0 dark:border-(--gray-700)">
                        <span class="{{ $title }} break-all font-mono text-xs font-bold sm:text-sm">{{ $application->reference_number }}</span>
                        <button type="button"
                            onclick="navigator.clipboard.writeText('{{ $application->reference_number }}'); this.querySelector('span').textContent = 'Copied';
                                     setTimeout(() => this.querySelector('span').textContent = 'Copy', 1500)"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded border border-(--gray-300) px-2.5 py-1.5 text-xs font-semibold text-(--gray-700) hover:bg-(--gray-50) sm:px-2 sm:py-0.5 dark:border-(--gray-600) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="9" y="9" width="11" height="11" rx="2" /><path d="M5 15V6a2 2 0 0 1 2-2h9" />
                            </svg>
                            <span>Copy</span>
                        </button>
                    </div>
                </div>

                @php
                    // Rows: label, value, stacked (long text sits under its label on phones too)
                    $rows = [
                        ['Full name', $application->applicant_name, false],
                        ['Age', $application->age, false],
                        ['Purpose', $application->purpose, false, 'pill'],
                        ['Issuing office', $application->issuing_office ?? null, false],
                        ['Address', $application->address, true],
                        ['Cancellation reason', $application->cancellation_reason, true],
                    ];
                @endphp

                <dl class="px-3 sm:grid sm:grid-cols-2 sm:gap-x-6 sm:px-6 sm:py-3">
                    @foreach ($rows as $row)
                        @if (filled($row[1]))
                            <div class="flex gap-1 border-b border-(--gray-100) py-3 dark:border-(--gray-700)
                                {{ $row[2] ? 'flex-col items-start sm:col-span-2' : 'items-center justify-between gap-4 sm:flex-col sm:items-start' }}">
                                <dt class="text-xs {{ $muted }} sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider">{{ $row[0] }}</dt>
                                <dd class="{{ $title }} text-xs font-semibold sm:text-sm {{ $row[2] ? '' : 'text-right sm:text-left' }} sm:mt-1">
                                    @if (($row[3] ?? null) === 'pill')
                                        <span class="inline-block rounded-sm border border-(--gray-300) px-2 py-0.5 text-xs font-medium dark:border-(--gray-600)">{{ $row[1] }}</span>
                                    @else
                                        {{ $row[1] }}
                                    @endif
                                </dd>
                            </div>
                        @endif
                    @endforeach

                    {{-- Phones only: the date also appears as a row --}}
                    <div class="flex items-center justify-between gap-4 py-3 sm:hidden">
                        <dt class="text-xs {{ $muted }}">Date submitted</dt>
                        <dd class="{{ $title }} font-mono text-xs">
                            {{ $application->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                        </dd>
                    </div>
                </dl>

                @if ($isRejected && $application->rejection_reason)
                    <div class="m-4 rounded-md border-l-4 border-red-500 bg-red-50 p-4 sm:m-5 sm:mx-6 sm:p-4 dark:bg-red-950/40">
                        <p class="text-sm font-semibold text-red-900 dark:text-red-200">Reason for rejection</p>
                        <p class="mt-1 text-sm leading-6 text-red-800 dark:text-red-300">{{ $application->rejection_reason }}</p>
                    </div>
                @endif
            </section>

            {{-- Messages --}}
            @if ($ticket)
                <section class="flex flex-col border-t border-(--gray-100) lg:col-span-2 lg:border-l lg:border-t-0 dark:border-(--gray-700)">
                    <div class="flex items-center justify-between gap-3 border-b border-(--gray-100) px-3 py-3.5 sm:px-5 sm:py-4 dark:border-(--gray-700)">
                        <h2 class="{{ $title }} text-sm font-semibold">Latest messages</h2>
                        <span class="{{ $label }} sm:hidden">{{ count($recentMessages) }} {{ Str::plural('update', count($recentMessages)) }}</span>
                        <a href="{{ route('citizen.tickets.show', $application) }}"
                            class="hidden text-xs font-semibold text-[#17325c] underline hover:no-underline sm:inline dark:text-(--blue-300)">Open ticket</a>
                    </div>

                    <ul class="flex-1 space-y-5 px-3 py-4 text-xs sm:space-y-6 sm:px-5 sm:py-5 sm:text-sm">
                        @foreach ($recentMessages as $message)
                            <li class="relative pl-6 sm:pl-7">
                                <span class="absolute left-0 top-1 h-2.5 w-2.5 rounded-full {{ $loop->last ? 'bg-green-500' : 'bg-(--gray-400)' }}" aria-hidden="true"></span>
                                @unless ($loop->last)
                                    <span class="absolute left-[4px] top-4 h-[calc(100%+1rem)] sm:h-[calc(100%+1.25rem)] w-px bg-(--gray-200) dark:bg-(--gray-700)" aria-hidden="true"></span>
                                @endunless

                                <div class="flex items-center justify-between gap-2">
                                    <p class="{{ $label }}">{{ $message->type ?? 'Update' }}</p>
                                    <p class="{{ $muted }} font-mono text-[11px]">
                                        {{ $message->created_at->timezone(config('app.timezone'))->format('M j, g:i A') }}
                                    </p>
                                </div>
                                <p class="mt-1.5 leading-5 text-(--gray-800) sm:leading-6 dark:text-(--gray-100)">{{ Str::limit($message->body, 120) }}</p>
                            </li>
                        @endforeach
                    </ul>

                    <div class="flex items-center justify-between gap-3 border-t border-(--gray-100) px-3 py-3.5 sm:px-5 sm:py-4 dark:border-(--gray-700)">
                        <div>
                            <p class="{{ $title }} text-xs font-semibold">Need assistance?</p>
                            <p class="{{ $muted }} text-xs">Reference ID auto-attached.</p>
                        </div>
                        <a href="{{ route('citizen.tickets.show', $application) }}"
                            class="{{ $box }} border-(--gray-300) bg-(--white) text-(--gray-800) hover:bg-(--gray-50) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-100) dark:hover:bg-(--gray-700)">
                            <span class="sm:hidden">Open ticket</span><span class="hidden sm:inline">Open Support Ticket</span>
                        </a>
                    </div>
                </section>
            @endif
        </div>
        </div>{{-- /single card --}}

        {{-- Cancel --}}
        @if ($application->isCancellable())
            <details @if ($errors->any()) open @endif class="{{ $card }} group">
                <summary
                    class="flex cursor-pointer list-none items-center justify-between px-3 py-3.5 text-xs font-semibold text-red-700 sm:px-6 sm:py-4 sm:text-sm dark:text-red-400">
                    Cancel application
                    <svg class="h-4 w-4 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                        aria-hidden="true">
                        <path d="M6 9l6 6 6-6" />
                    </svg>
                </summary>

                <div class="border-t border-(--gray-100) px-3 py-4 sm:px-6 sm:py-5 dark:border-(--gray-700)">
                    <p class="text-xs leading-5 sm:text-sm sm:leading-6 text-(--gray-600) dark:text-(--gray-300)">
                        You can cancel this pending application within two hours of submission. Please provide a reason.
                    </p>

                    @if ($errors->any())
                        <div role="alert" class="mt-3 text-sm font-medium text-red-700 dark:text-red-400">
                            {{ $errors->first('cancellation_reason') }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('citizen.applications.cancel', $application) }}"
                        class="mt-4 space-y-3">
                        @csrf
                        <textarea name="cancellation_reason" required minlength="5" maxlength="500" rows="3"
                            placeholder="Reason for cancellation"
                            class="block w-full rounded-md border border-(--gray-300) bg-(--white) p-2.5 text-xs sm:p-3 sm:text-sm text-(--gray-900) outline-none placeholder:text-(--gray-400) focus:border-red-500 focus:ring-2 focus:ring-red-500/20 dark:border-(--gray-600) dark:bg-(--gray-900) dark:text-(--gray-50)">{{ old('cancellation_reason') }}</textarea>
                        <button
                            class="rounded-md bg-red-600 px-4 py-2 text-xs font-semibold sm:px-5 sm:py-2.5 sm:text-sm text-white hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">
                            Cancel application
                        </button>
                    </form>
                </div>
            </details>
        @endif
    </div>
@endsection
@section('hide_footer', true)