@extends('layouts.citizen')

@section('title', 'Review Application')
@section('back_url', route('citizen.applications'))
@section('back_title', 'My Applications')

@section('content')
    <div class="space-y-4 sm:space-y-6">
        {{-- Header --}}
        <header class="hidden space-y-2 sm:block">
            <div class="flex flex-wrap items-center justify-between gap-2 sm:gap-3">
                <div>
                    <h1 class="text-lg font-bold tracking-tight text-(--blue-900) sm:text-2xl md:text-3xl dark:text-(--blue-300)">
                        {{ $documentTitle ?? 'Certificate of indigency' }}
                    </h1>
                    <p class="mt-0.5 text-xs text-(--gray-600) sm:mt-1 sm:text-sm dark:text-(--gray-300)">Review the details of your submitted application.</p>
                </div>

                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                    {{-- Status pill --}}
                    <span data-tone="{{ match ($application->status) {
                            'pending', 'resubmission_required' => 'amber',
                            'processing' => 'blue',
                            'approved' => 'green',
                            'rejected' => 'red',
                            default => 'slate',
                        } }}"
                        class="group/pill inline-flex items-center gap-1.5 rounded border border-transparent px-2.5 py-1.5 text-xs font-semibold capitalize ring-1 sm:gap-2 sm:px-4 sm:py-2 sm:text-sm
                            data-[tone=amber]:bg-amber-50 data-[tone=amber]:text-amber-800 data-[tone=amber]:ring-amber-200 dark:data-[tone=amber]:bg-amber-900/30 dark:data-[tone=amber]:text-amber-300 dark:data-[tone=amber]:ring-amber-800
                            data-[tone=blue]:bg-blue-50 data-[tone=blue]:text-blue-800 data-[tone=blue]:ring-blue-200 dark:data-[tone=blue]:bg-blue-900/30 dark:data-[tone=blue]:text-blue-300 dark:data-[tone=blue]:ring-blue-800
                            data-[tone=green]:bg-green-50 data-[tone=green]:text-green-800 data-[tone=green]:ring-green-200 dark:data-[tone=green]:bg-green-900/30 dark:data-[tone=green]:text-green-300 dark:data-[tone=green]:ring-green-800
                            data-[tone=red]:bg-red-50 data-[tone=red]:text-red-800 data-[tone=red]:ring-red-200 dark:data-[tone=red]:bg-red-900/30 dark:data-[tone=red]:text-red-300 dark:data-[tone=red]:ring-red-800
                            data-[tone=slate]:bg-slate-100 data-[tone=slate]:text-slate-700 data-[tone=slate]:ring-slate-200 dark:data-[tone=slate]:bg-slate-700 dark:data-[tone=slate]:text-slate-200 dark:data-[tone=slate]:ring-slate-600">
                        <span class="h-2 w-2 rounded-full group-data-[tone=amber]/pill:bg-amber-500 group-data-[tone=blue]/pill:bg-blue-500 group-data-[tone=green]/pill:bg-green-500 group-data-[tone=red]/pill:bg-red-500 group-data-[tone=slate]/pill:bg-slate-400" aria-hidden="true"></span>
                        {{ str_replace('_', ' ', $application->status) }}
                    </span>

                    @if ($application->status === 'resubmission_required')
                        <a class="inline-flex items-center gap-1.5 rounded border border-transparent bg-blue-800 px-2.5 py-1.5 text-xs font-semibold text-white sm:gap-2 sm:px-4 sm:py-2 sm:text-sm" href="{{ route('citizen.resubmissions.edit', $application) }}">Resubmit</a>
                    @endif
                    <a href="{{ route('citizen.applications') }}"
                        class="inline-flex items-center gap-1.5 rounded border border-(--gray-300) bg-(--white) px-2.5 py-1.5 text-xs font-semibold text-(--gray-700) transition hover:bg-(--gray-50) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-300) sm:gap-2 sm:px-4 sm:py-2 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">Back</a>
                </div>
            </div>
        </header>

        {{-- Single card --}}
        <div class="overflow-hidden rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--blue-870)">

            {{-- Status stepper --}}
            <nav aria-label="Application progress" class="border-b border-(--gray-100) px-2 py-4 sm:px-8 sm:py-6 dark:border-(--gray-700)">
                <ol class="flex items-start">

                    {{-- Step 1: Submitted --}}
                    <li data-state="{{ $application->status === 'pending' ? 'current' : 'done' }}"
                        @if ($application->status === 'pending') aria-current="step" @endif
                        class="group/step relative flex flex-1 flex-col items-center text-center data-[state=current]:text-(--gray-900) data-[state=done]:text-(--gray-900) dark:data-[state=current]:text-(--gray-50) dark:data-[state=done]:text-(--gray-50)">
                        <span class="absolute left-1/2 top-3 z-0 h-0.5 w-full bg-(--gray-200) sm:top-4 dark:bg-(--gray-700)" aria-hidden="true"></span>
                        <span class="absolute left-1/2 top-3 z-0 hidden h-0.5 w-full bg-green-500 group-data-[state=done]/step:block sm:top-4" aria-hidden="true"></span>

                        <span class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold sm:h-8 sm:w-8 sm:text-sm group-data-[state=done]/step:bg-green-500 group-data-[state=done]/step:text-white group-data-[state=current]/step:bg-blue-600 group-data-[state=current]/step:text-white group-data-[state=current]/step:ring-2 group-data-[state=current]/step:ring-blue-200 sm:group-data-[state=current]/step:ring-4 dark:group-data-[state=current]/step:ring-blue-900">
                            <svg class="hidden h-3 w-3 group-data-[state=done]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                            <span class="absolute hidden h-full w-full animate-ping rounded-full bg-blue-400 opacity-40 group-data-[state=current]/step:inline-flex" aria-hidden="true"></span>
                            <span class="relative hidden h-1.5 w-1.5 rounded-full bg-white group-data-[state=current]/step:block sm:h-2.5 sm:w-2.5"></span>
                        </span>

                        <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">Submitted</p>
                        <p class="hidden text-[10px] font-normal text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">Request received</p>
                    </li>

                    {{-- Step 2: Processing / Resubmit needed --}}
                    <li data-state="{{ match ($application->status) {
                            'pending' => 'upcoming',
                            'resubmission_required' => 'warning',
                            'processing' => 'current',
                            'cancelled' => 'cancelled',
                            default => 'done',
                        } }}"
                        @if (in_array($application->status, ['processing', 'resubmission_required'], true)) aria-current="step" @endif
                        class="group/step relative flex flex-1 flex-col items-center text-center
                            data-[state=current]:text-(--gray-900) data-[state=done]:text-(--gray-900) data-[state=warning]:text-amber-700 data-[state=upcoming]:text-(--gray-500) data-[state=cancelled]:text-(--gray-500)
                            dark:data-[state=current]:text-(--gray-50) dark:data-[state=done]:text-(--gray-50) dark:data-[state=warning]:text-amber-400 dark:data-[state=upcoming]:text-(--gray-400) dark:data-[state=cancelled]:text-(--gray-400)">
                        <span class="absolute left-1/2 top-3 z-0 h-0.5 w-full bg-(--gray-200) sm:top-4 dark:bg-(--gray-700)" aria-hidden="true"></span>
                        <span class="absolute left-1/2 top-3 z-0 hidden h-0.5 w-full bg-green-500 group-data-[state=done]/step:block sm:top-4" aria-hidden="true"></span>

                        <span class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full border-2 text-xs font-bold sm:h-8 sm:w-8 sm:text-sm
                            group-data-[state=done]/step:border-green-500 group-data-[state=done]/step:bg-green-500 group-data-[state=done]/step:text-white
                            group-data-[state=current]/step:border-blue-600 group-data-[state=current]/step:bg-blue-600 group-data-[state=current]/step:text-white group-data-[state=current]/step:ring-2 group-data-[state=current]/step:ring-blue-200 sm:group-data-[state=current]/step:ring-4 dark:group-data-[state=current]/step:ring-blue-900
                            group-data-[state=warning]/step:border-amber-500 group-data-[state=warning]/step:bg-amber-500 group-data-[state=warning]/step:text-white group-data-[state=warning]/step:ring-2 group-data-[state=warning]/step:ring-amber-200 sm:group-data-[state=warning]/step:ring-4 dark:group-data-[state=warning]/step:ring-amber-900
                            group-data-[state=cancelled]/step:border-slate-400 group-data-[state=cancelled]/step:bg-slate-400 group-data-[state=cancelled]/step:text-white
                            group-data-[state=upcoming]/step:border-(--gray-300) group-data-[state=upcoming]/step:bg-(--white) group-data-[state=upcoming]/step:text-(--gray-400) dark:group-data-[state=upcoming]/step:border-(--gray-600) dark:group-data-[state=upcoming]/step:bg-(--gray-800)">
                            <svg class="hidden h-3 w-3 group-data-[state=done]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                            <svg class="hidden h-3 w-3 group-data-[state=cancelled]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
                            <svg class="hidden h-3 w-3 group-data-[state=warning]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 6v8M12 18h.01" /></svg>
                            <span class="absolute hidden h-full w-full animate-ping rounded-full bg-blue-400 opacity-40 group-data-[state=current]/step:inline-flex" aria-hidden="true"></span>
                            <span class="relative hidden h-1.5 w-1.5 rounded-full bg-white group-data-[state=current]/step:block sm:h-2.5 sm:w-2.5"></span>
                            <span class="hidden group-data-[state=upcoming]/step:inline">2</span>
                        </span>

                        <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">
                            {{ $application->status === 'resubmission_required' ? 'Resubmit needed' : 'Processing' }}
                        </p>
                        <p class="hidden text-[10px] font-normal text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">
                            {{ $application->status === 'resubmission_required' ? 'Update the requested items' : 'Barangay is reviewing' }}
                        </p>
                    </li>

                    {{-- Step 3: Decision --}}
                    <li data-state="{{ match ($application->status) {
                            'approved' => 'done',
                            'rejected' => 'error',
                            'cancelled' => 'cancelled',
                            default => 'upcoming',
                        } }}"
                        class="group/step relative flex flex-1 flex-col items-center text-center
                            data-[state=done]:text-(--gray-900) data-[state=error]:text-red-700 data-[state=upcoming]:text-(--gray-500) data-[state=cancelled]:text-(--gray-500)
                            dark:data-[state=done]:text-(--gray-50) dark:data-[state=error]:text-red-400 dark:data-[state=upcoming]:text-(--gray-400) dark:data-[state=cancelled]:text-(--gray-400)">
                        @unless (in_array($application->status, ['rejected', 'cancelled'], true))
                            <span class="absolute left-1/2 top-3 z-0 h-0.5 w-full bg-(--gray-200) sm:top-4 dark:bg-(--gray-700)" aria-hidden="true"></span>
                            <span class="absolute left-1/2 top-3 z-0 hidden h-0.5 w-full bg-green-500 group-data-[state=done]/step:block sm:top-4" aria-hidden="true"></span>
                        @endunless

                        <span class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full border-2 text-xs font-bold sm:h-8 sm:w-8 sm:text-sm
                            group-data-[state=done]/step:border-green-500 group-data-[state=done]/step:bg-green-500 group-data-[state=done]/step:text-white
                            group-data-[state=error]/step:border-red-500 group-data-[state=error]/step:bg-red-500 group-data-[state=error]/step:text-white
                            group-data-[state=cancelled]/step:border-slate-400 group-data-[state=cancelled]/step:bg-slate-400 group-data-[state=cancelled]/step:text-white
                            group-data-[state=upcoming]/step:border-(--gray-300) group-data-[state=upcoming]/step:bg-(--white) group-data-[state=upcoming]/step:text-(--gray-400) dark:group-data-[state=upcoming]/step:border-(--gray-600) dark:group-data-[state=upcoming]/step:bg-(--gray-800)">
                            <svg class="hidden h-3 w-3 group-data-[state=done]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                            <svg class="hidden h-3 w-3 group-data-[state=error]/step:block group-data-[state=cancelled]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
                            <span class="hidden group-data-[state=upcoming]/step:inline">3</span>
                        </span>

                        <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">
                            {{ match ($application->status) {
                                'rejected' => 'Rejected',
                                'cancelled' => 'Cancelled',
                                default => 'Approved',
                            } }}
                        </p>
                        <p class="hidden text-[10px] font-normal text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">
                            {{ match ($application->status) {
                                'rejected' => 'See the reason below',
                                'cancelled' => 'Request cancelled',
                                default => 'Decision made',
                            } }}
                        </p>
                    </li>

                    {{-- Step 4: Blockchain (approved path only) --}}
                    @unless (in_array($application->status, ['rejected', 'cancelled'], true))
                        <li data-state="{{ ($blockchainConfirmed ?? false) ? 'done' : ($application->status === 'approved' ? 'current' : 'upcoming') }}"
                            @if (! ($blockchainConfirmed ?? false) && $application->status === 'approved') aria-current="step" @endif
                            class="group/step relative flex flex-1 flex-col items-center text-center data-[state=current]:text-(--gray-900) data-[state=done]:text-(--gray-900) data-[state=upcoming]:text-(--gray-500) dark:data-[state=current]:text-(--gray-50) dark:data-[state=done]:text-(--gray-50) dark:data-[state=upcoming]:text-(--gray-400)">
                            <span class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full border-2 text-xs font-bold sm:h-8 sm:w-8 sm:text-sm
                                group-data-[state=done]/step:border-green-500 group-data-[state=done]/step:bg-green-500 group-data-[state=done]/step:text-white
                                group-data-[state=current]/step:border-blue-600 group-data-[state=current]/step:bg-blue-600 group-data-[state=current]/step:text-white group-data-[state=current]/step:ring-2 group-data-[state=current]/step:ring-blue-200 sm:group-data-[state=current]/step:ring-4 dark:group-data-[state=current]/step:ring-blue-900
                                group-data-[state=upcoming]/step:border-(--gray-300) group-data-[state=upcoming]/step:bg-(--white) group-data-[state=upcoming]/step:text-(--gray-400) dark:group-data-[state=upcoming]/step:border-(--gray-600) dark:group-data-[state=upcoming]/step:bg-(--gray-800)">
                                <svg class="hidden h-3 w-3 group-data-[state=done]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                                <span class="absolute hidden h-full w-full animate-ping rounded-full bg-blue-400 opacity-40 group-data-[state=current]/step:inline-flex" aria-hidden="true"></span>
                                <span class="relative hidden h-1.5 w-1.5 rounded-full bg-white group-data-[state=current]/step:block sm:h-2.5 sm:w-2.5"></span>
                                <span class="hidden group-data-[state=upcoming]/step:inline">4</span>
                            </span>

                            <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">
                                {{ ($blockchainConfirmed ?? false) ? 'Blockchain confirmed' : 'Authenticated' }}
                            </p>
                            <p class="hidden text-[10px] font-normal text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">
                                {{ ($blockchainConfirmed ?? false) ? 'PDF ready to download' : 'Awaiting blockchain confirmation' }}
                            </p>
                        </li>
                    @endunless
                </ol>
            </nav>

            {{-- Resubmission banner --}}
            @if ($application->status === 'resubmission_required')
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
            @if ($application->status === 'approved')
                <div class="m-3 flex flex-wrap items-center justify-between gap-3 rounded-md bg-(--blue-900) px-3 py-3 text-white sm:m-5 sm:gap-4 sm:rounded-lg sm:px-5 sm:py-4">
                    <div class="flex items-center gap-2 sm:gap-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded bg-white/10 sm:h-9 sm:w-9 sm:rounded-md">
                            <svg class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                        </span>
                        <div>
                            <p class="flex flex-wrap items-center gap-1.5 text-xs font-bold sm:gap-2 sm:text-sm">
                                Your {{ $documentTitle ?? 'certificate' }} PDF is {{ ($blockchainConfirmed ?? false) ? 'ready' : 'being prepared' }}
                            </p>
                            <p class="text-[11px] leading-4 text-white/70 sm:text-xs">
                                @if ($blockchainConfirmed ?? false)
                                    Your request was approved. Your verifiable PDF certificate is now available on the Documents page.
                                @else
                                    Your request was approved. Your PDF will be available after blockchain confirmation.
                                @endif
                            </p>
                        </div>
                    </div>

                    @if ($blockchainConfirmed ?? false)
                        <a href="{{ route('citizen.documents') }}"
                            class="inline-flex w-full items-center justify-center gap-2 rounded bg-(--celadon-500) px-3 py-1.5 text-xs font-bold text-(--blue-850) hover:bg-(--green-300) sm:w-auto sm:px-4 sm:py-2 sm:text-sm">
                            View on Documents Page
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
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-(--gray-500) dark:text-(--gray-400)">Reference number</p>
                            <div class="text-right">
                                <p class="hidden text-[11px] font-semibold uppercase tracking-wider text-(--gray-500) sm:block dark:text-(--gray-400)">Date submitted</p>
                                <p class="font-mono text-xs text-(--gray-900) sm:mt-1 dark:text-(--gray-50)">
                                    {{ $application->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                                </p>
                            </div>
                        </div>

                        {{-- Reference: boxed on phones, inline on larger screens --}}
                        <div class="mt-3 flex items-center justify-between gap-2 rounded-md border border-(--gray-200) px-3 py-2.5 sm:-mt-4 sm:justify-start sm:border-0 sm:p-0 dark:border-(--gray-700)">
                            <span class="break-all font-mono text-xs font-bold text-(--gray-900) sm:text-sm dark:text-(--gray-50)">{{ $application->reference_number }}</span>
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

                    <dl class="px-3 sm:grid sm:grid-cols-2 sm:gap-x-6 sm:px-6 sm:py-3">
                        @if (filled($application->applicant_name))
                            <div class="flex items-center justify-between gap-4 border-b border-(--gray-100) py-3 sm:flex-col sm:items-start dark:border-(--gray-700)">
                                <dt class="text-xs text-(--gray-500) sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider dark:text-(--gray-400)">Full name</dt>
                                <dd class="text-right text-xs font-semibold text-(--gray-900) sm:mt-1 sm:text-left sm:text-sm dark:text-(--gray-50)">{{ $application->applicant_name }}</dd>
                            </div>
                        @endif

                        @if (filled($application->age))
                            <div class="flex items-center justify-between gap-4 border-b border-(--gray-100) py-3 sm:flex-col sm:items-start dark:border-(--gray-700)">
                                <dt class="text-xs text-(--gray-500) sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider dark:text-(--gray-400)">Age</dt>
                                <dd class="text-right text-xs font-semibold text-(--gray-900) sm:mt-1 sm:text-left sm:text-sm dark:text-(--gray-50)">{{ $application->age }}</dd>
                            </div>
                        @endif

                        @if (filled($application->purpose))
                            <div class="flex items-center justify-between gap-4 border-b border-(--gray-100) py-3 sm:flex-col sm:items-start dark:border-(--gray-700)">
                                <dt class="text-xs text-(--gray-500) sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider dark:text-(--gray-400)">Purpose</dt>
                                <dd class="text-right text-xs font-semibold text-(--gray-900) sm:mt-1 sm:text-left sm:text-sm dark:text-(--gray-50)">
                                    <span class="inline-block rounded-sm border border-(--gray-300) px-2 py-0.5 text-xs font-medium dark:border-(--gray-600)">{{ $application->purpose }}</span>
                                </dd>
                            </div>
                        @endif

                        @if (filled($application->issuing_office ?? null))
                            <div class="flex items-center justify-between gap-4 border-b border-(--gray-100) py-3 sm:flex-col sm:items-start dark:border-(--gray-700)">
                                <dt class="text-xs text-(--gray-500) sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider dark:text-(--gray-400)">Issuing office</dt>
                                <dd class="text-right text-xs font-semibold text-(--gray-900) sm:mt-1 sm:text-left sm:text-sm dark:text-(--gray-50)">{{ $application->issuing_office }}</dd>
                            </div>
                        @endif

                        @if (filled($application->address))
                            <div class="flex flex-col items-start gap-1 border-b border-(--gray-100) py-3 sm:col-span-2 dark:border-(--gray-700)">
                                <dt class="text-xs text-(--gray-500) sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider dark:text-(--gray-400)">Address</dt>
                                <dd class="text-xs font-semibold text-(--gray-900) sm:mt-1 sm:text-sm dark:text-(--gray-50)">{{ $application->address }}</dd>
                            </div>
                        @endif

                        @if (filled($application->cancellation_reason))
                            <div class="flex flex-col items-start gap-1 border-b border-(--gray-100) py-3 sm:col-span-2 dark:border-(--gray-700)">
                                <dt class="text-xs text-(--gray-500) sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider dark:text-(--gray-400)">Cancellation reason</dt>
                                <dd class="text-xs font-semibold text-(--gray-900) sm:mt-1 sm:text-sm dark:text-(--gray-50)">{{ $application->cancellation_reason }}</dd>
                            </div>
                        @endif

                        {{-- Phones only: the date also appears as a row --}}
                        <div class="flex items-center justify-between gap-4 py-3 sm:hidden">
                            <dt class="text-xs text-(--gray-500) dark:text-(--gray-400)">Date submitted</dt>
                            <dd class="font-mono text-xs text-(--gray-900) dark:text-(--gray-50)">
                                {{ $application->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                            </dd>
                        </div>
                    </dl>

                    @if ($application->status === 'rejected' && $application->rejection_reason)
                        <div class="m-4 rounded-md border-l-4 border-red-500 bg-red-50 p-4 sm:m-5 sm:mx-6 dark:bg-red-950/40">
                            <p class="text-sm font-semibold text-red-900 dark:text-red-200">Reason for rejection</p>
                            <p class="mt-1 text-sm leading-6 text-red-800 dark:text-red-300">{{ $application->rejection_reason }}</p>
                        </div>
                    @endif
                </section>

                {{-- Messages --}}
                @if ($ticket)
                    <section class="flex flex-col border-t border-(--gray-100) lg:col-span-2 lg:border-l lg:border-t-0 dark:border-(--gray-700)">
                        <div class="flex items-center justify-between gap-3 border-b border-(--gray-100) px-3 py-3.5 sm:px-5 sm:py-4 dark:border-(--gray-700)">
                            <h2 class="text-sm font-semibold text-(--gray-900) dark:text-(--gray-50)">Latest messages</h2>
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-(--gray-500) sm:hidden dark:text-(--gray-400)">{{ count($recentMessages) }} {{ Str::plural('update', count($recentMessages)) }}</span>
                            <a href="{{ route('citizen.tickets.show', $application) }}"
                                class="hidden text-xs font-semibold text-[#17325c] underline hover:no-underline sm:inline dark:text-(--blue-300)">Open ticket</a>
                        </div>

                        <ul class="flex-1 space-y-5 px-3 py-4 text-xs sm:space-y-6 sm:px-5 sm:py-5 sm:text-sm">
                            @foreach ($recentMessages as $message)
                                <li class="relative pl-6 sm:pl-7">
                                    @if ($loop->last)
                                        <span class="absolute left-0 top-1 h-2.5 w-2.5 rounded-full bg-green-500" aria-hidden="true"></span>
                                    @else
                                        <span class="absolute left-0 top-1 h-2.5 w-2.5 rounded-full bg-(--gray-400)" aria-hidden="true"></span>
                                        <span class="absolute left-1 top-4 h-[calc(100%+1rem)] w-px bg-(--gray-200) sm:h-[calc(100%+1.25rem)] dark:bg-(--gray-700)" aria-hidden="true"></span>
                                    @endif

                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-(--gray-500) dark:text-(--gray-400)">{{ $message->type ?? 'Update' }}</p>
                                        <p class="font-mono text-[11px] text-(--gray-500) dark:text-(--gray-400)">
                                            {{ $message->created_at->timezone(config('app.timezone'))->format('M j, g:i A') }}
                                        </p>
                                    </div>
                                    <p class="mt-1.5 leading-5 text-(--gray-800) sm:leading-6 dark:text-(--gray-100)">{{ Str::limit($message->body, 120) }}</p>
                                </li>
                            @endforeach
                        </ul>

                        <div class="flex items-center justify-between gap-3 border-t border-(--gray-100) px-3 py-3.5 sm:px-5 sm:py-4 dark:border-(--gray-700)">
                            <div>
                                <p class="text-xs font-semibold text-(--gray-900) dark:text-(--gray-50)">Need assistance?</p>
                                <p class="text-xs text-(--gray-500) dark:text-(--gray-400)">Reference ID auto-attached.</p>
                            </div>
                            <a href="{{ route('citizen.tickets.show', $application) }}"
                                class="inline-flex items-center gap-1.5 rounded border border-(--gray-300) bg-(--white) px-2.5 py-1.5 text-xs font-semibold text-(--gray-800) hover:bg-(--gray-50) sm:gap-2 sm:px-4 sm:py-2 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-100) dark:hover:bg-(--gray-700)">
                                <span class="sm:hidden">Open ticket</span><span class="hidden sm:inline">Open Support Ticket</span>
                            </a>
                        </div>
                    </section>
                @endif
            </div>
        </div>{{-- /single card --}}

        {{-- Cancel --}}
        @if ($application->isCancellable())
            <details @if ($errors->any()) open @endif class="group rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--blue-870)">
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
                    <p class="text-xs leading-5 text-(--gray-600) sm:text-sm sm:leading-6 dark:text-(--gray-300)">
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
                            class="block w-full rounded-md border border-(--gray-300) bg-(--white) p-2.5 text-xs text-(--gray-900) outline-none placeholder:text-(--gray-400) focus:border-red-500 focus:ring-2 focus:ring-red-500/20 sm:p-3 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-900) dark:text-(--gray-50)">{{ old('cancellation_reason') }}</textarea>
                        <button
                            class="rounded-md bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600 sm:px-5 sm:py-2.5 sm:text-sm">
                            Cancel application
                        </button>
                    </form>
                </div>
            </details>
        @endif
    </div>
@endsection
@section('hide_footer', true)