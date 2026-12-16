@extends('layouts.citizen')

@section('title', 'Review Application')
@section('back_url', route('citizen.applications'))
@section('back_title', 'My Applications')

@section('content')
    @include('citizen.applications.partials.payment-dialog')
    @php($ticketClosed = $ticket?->status === \App\Models\Ticket::CLOSED)

    <div class="space-y-4 sm:space-y-6">
        @if ($application->status === 'approved')
            @include('citizen.applications.partials.payment')
        @endif
        {{-- Header --}}
        <header class="border-(--gray-200) dark:border-(--gray-700) hidden space-y-2 border-b pb-4 sm:block">
            <div class="flex flex-wrap items-center justify-between gap-2 sm:gap-3">
                <div>
                    <h1
                        class="text-(--blue-900) dark:text-(--blue-300) text-lg font-bold tracking-tight sm:text-2xl md:text-3xl">
                        {{ $documentTitle ?? 'Certificate of indigency' }}
                    </h1>
                    <p class="text-(--gray-600) dark:text-(--gray-300) mt-0.5 text-xs sm:mt-1 sm:text-sm">Review the details
                        of your submitted application.</p>
                </div>

                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                    {{-- Status pill --}}
                    <span
                        data-tone="{{ match ($application->status) {
                            'pending', 'resubmission_required' => 'amber',
                            'processing' => 'blue',
                            'approved' => 'green',
                            'rejected' => 'red',
                            default => 'slate',
                        } }}"
                        class="group/pill inline-flex items-center gap-1.5 rounded border border-transparent px-2.5 py-1.5 text-xs font-semibold capitalize ring-1 data-[tone=amber]:bg-amber-50 data-[tone=blue]:bg-blue-50 data-[tone=green]:bg-green-50 data-[tone=red]:bg-red-50 data-[tone=slate]:bg-slate-100 data-[tone=amber]:text-amber-800 data-[tone=blue]:text-blue-800 data-[tone=green]:text-green-800 data-[tone=red]:text-red-800 data-[tone=slate]:text-slate-700 data-[tone=amber]:ring-amber-200 data-[tone=blue]:ring-blue-200 data-[tone=green]:ring-green-200 data-[tone=red]:ring-red-200 data-[tone=slate]:ring-slate-200 sm:gap-2 sm:px-4 sm:py-2 sm:text-sm dark:data-[tone=amber]:bg-amber-900/30 dark:data-[tone=blue]:bg-blue-900/30 dark:data-[tone=green]:bg-green-900/30 dark:data-[tone=red]:bg-red-900/30 dark:data-[tone=slate]:bg-slate-700 dark:data-[tone=amber]:text-amber-300 dark:data-[tone=blue]:text-blue-300 dark:data-[tone=green]:text-green-300 dark:data-[tone=red]:text-red-300 dark:data-[tone=slate]:text-slate-200 dark:data-[tone=amber]:ring-amber-800 dark:data-[tone=blue]:ring-blue-800 dark:data-[tone=green]:ring-green-800 dark:data-[tone=red]:ring-red-800 dark:data-[tone=slate]:ring-slate-600">
                        <span
                            class="h-2 w-2 rounded-full group-data-[tone=amber]/pill:bg-amber-500 group-data-[tone=blue]/pill:bg-blue-500 group-data-[tone=green]/pill:bg-green-500 group-data-[tone=red]/pill:bg-red-500 group-data-[tone=slate]/pill:bg-slate-400"
                            aria-hidden="true"></span>
                        {{ str_replace('_', ' ', $application->status) }}
                    </span>

                    <a href="{{ route('citizen.applications') }}"
                        class="border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700) inline-flex items-center gap-1.5 rounded border px-2.5 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:gap-2 sm:px-4 sm:py-2 sm:text-sm">Back</a>
                </div>
            </div>
        </header>

        {{-- Single card --}}
        <div
            class="border-(--gray-200) bg-(--white) dark:border-(--gray-700) dark:bg-(--blue-870) overflow-hidden rounded-lg border shadow-sm">

            {{-- Status stepper --}}
            <nav aria-label="Application progress"
                class="border-(--gray-100) dark:border-(--gray-700) border-b px-2 py-4 sm:px-8 sm:py-6">
                <ol class="flex items-start">

                    {{-- Step 1: Submitted --}}
                    <li data-state="{{ $application->status === 'pending' ? 'current' : 'done' }}"
                        @if ($application->status === 'pending') aria-current="step" @endif
                        class="group/step data-[state=current]:text-(--gray-900) data-[state=done]:text-(--gray-900) dark:data-[state=current]:text-(--gray-50) dark:data-[state=done]:text-(--gray-50) relative flex flex-1 flex-col items-center text-center">
                        <span class="bg-(--gray-200) dark:bg-(--gray-700) absolute left-1/2 top-3 z-0 h-0.5 w-full sm:top-4"
                            aria-hidden="true"></span>
                        <span
                            class="absolute left-1/2 top-3 z-0 hidden h-0.5 w-full bg-green-500 group-data-[state=done]/step:block sm:top-4"
                            aria-hidden="true"></span>

                        <span
                            class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold group-data-[state=current]/step:bg-blue-600 group-data-[state=done]/step:bg-green-500 group-data-[state=current]/step:text-white group-data-[state=done]/step:text-white group-data-[state=current]/step:ring-2 group-data-[state=current]/step:ring-blue-200 sm:h-8 sm:w-8 sm:text-sm sm:group-data-[state=current]/step:ring-4 dark:group-data-[state=current]/step:ring-blue-900">
                            <svg class="hidden h-3 w-3 group-data-[state=done]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"
                                stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 13l4 4L19 7" />
                            </svg>
                            <span
                                class="absolute hidden h-full w-full animate-ping rounded-full bg-blue-400 opacity-40 group-data-[state=current]/step:inline-flex"
                                aria-hidden="true"></span>
                            <span
                                class="relative hidden h-1.5 w-1.5 rounded-full bg-white group-data-[state=current]/step:block sm:h-2.5 sm:w-2.5"></span>
                        </span>

                        <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">Submitted</p>
                        <p
                            class="text-(--gray-500) dark:text-(--gray-400) hidden text-[10px] font-normal sm:block md:text-xs">
                            Request received</p>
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
                        class="group/step data-[state=current]:text-(--gray-900) data-[state=done]:text-(--gray-900) data-[state=upcoming]:text-(--gray-500) data-[state=cancelled]:text-(--gray-500) dark:data-[state=current]:text-(--gray-50) dark:data-[state=done]:text-(--gray-50) dark:data-[state=upcoming]:text-(--gray-400) dark:data-[state=cancelled]:text-(--gray-400) relative flex flex-1 flex-col items-center text-center data-[state=warning]:text-amber-700 dark:data-[state=warning]:text-amber-400">
                        <span class="bg-(--gray-200) dark:bg-(--gray-700) absolute left-1/2 top-3 z-0 h-0.5 w-full sm:top-4"
                            aria-hidden="true"></span>
                        <span
                            class="absolute left-1/2 top-3 z-0 hidden h-0.5 w-full bg-green-500 group-data-[state=done]/step:block sm:top-4"
                            aria-hidden="true"></span>

                        <span
                            class="group-data-[state=upcoming]/step:border-(--gray-300) group-data-[state=upcoming]/step:bg-(--white) group-data-[state=upcoming]/step:text-(--gray-400) dark:group-data-[state=upcoming]/step:border-(--gray-600) dark:group-data-[state=upcoming]/step:bg-(--gray-800) relative z-10 flex h-6 w-6 items-center justify-center rounded-full border-2 text-xs font-bold group-data-[state=cancelled]/step:border-slate-400 group-data-[state=current]/step:border-blue-600 group-data-[state=done]/step:border-green-500 group-data-[state=warning]/step:border-amber-500 group-data-[state=cancelled]/step:bg-slate-400 group-data-[state=current]/step:bg-blue-600 group-data-[state=done]/step:bg-green-500 group-data-[state=warning]/step:bg-amber-500 group-data-[state=cancelled]/step:text-white group-data-[state=current]/step:text-white group-data-[state=done]/step:text-white group-data-[state=warning]/step:text-white group-data-[state=current]/step:ring-2 group-data-[state=warning]/step:ring-2 group-data-[state=current]/step:ring-blue-200 group-data-[state=warning]/step:ring-amber-200 sm:h-8 sm:w-8 sm:text-sm sm:group-data-[state=current]/step:ring-4 sm:group-data-[state=warning]/step:ring-4 dark:group-data-[state=current]/step:ring-blue-900 dark:group-data-[state=warning]/step:ring-amber-900">
                            <svg class="hidden h-3 w-3 group-data-[state=done]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"
                                stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 13l4 4L19 7" />
                            </svg>
                            <svg class="hidden h-3 w-3 group-data-[state=cancelled]/step:block sm:h-4 sm:w-4"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M6 6l12 12M18 6L6 18" />
                            </svg>
                            <svg class="hidden h-3 w-3 group-data-[state=warning]/step:block sm:h-4 sm:w-4"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 6v8M12 18h.01" />
                            </svg>
                            <span
                                class="absolute hidden h-full w-full animate-ping rounded-full bg-blue-400 opacity-40 group-data-[state=current]/step:inline-flex"
                                aria-hidden="true"></span>
                            <span
                                class="relative hidden h-1.5 w-1.5 rounded-full bg-white group-data-[state=current]/step:block sm:h-2.5 sm:w-2.5"></span>
                            <span class="hidden group-data-[state=upcoming]/step:inline">2</span>
                        </span>

                        <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">
                            {{ $application->status === 'resubmission_required' ? 'Resubmit needed' : 'Processing' }}
                        </p>
                        <p
                            class="text-(--gray-500) dark:text-(--gray-400) hidden text-[10px] font-normal sm:block md:text-xs">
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
                        class="group/step data-[state=done]:text-(--gray-900) data-[state=upcoming]:text-(--gray-500) data-[state=cancelled]:text-(--gray-500) dark:data-[state=done]:text-(--gray-50) dark:data-[state=upcoming]:text-(--gray-400) dark:data-[state=cancelled]:text-(--gray-400) relative flex flex-1 flex-col items-center text-center data-[state=error]:text-red-700 dark:data-[state=error]:text-red-400">
                        @unless (in_array($application->status, ['rejected', 'cancelled'], true))
                            <span class="bg-(--gray-200) dark:bg-(--gray-700) absolute left-1/2 top-3 z-0 h-0.5 w-full sm:top-4"
                                aria-hidden="true"></span>
                            <span
                                class="absolute left-1/2 top-3 z-0 hidden h-0.5 w-full bg-green-500 group-data-[state=done]/step:block sm:top-4"
                                aria-hidden="true"></span>
                        @endunless

                        <span
                            class="group-data-[state=upcoming]/step:border-(--gray-300) group-data-[state=upcoming]/step:bg-(--white) group-data-[state=upcoming]/step:text-(--gray-400) dark:group-data-[state=upcoming]/step:border-(--gray-600) dark:group-data-[state=upcoming]/step:bg-(--gray-800) relative z-10 flex h-6 w-6 items-center justify-center rounded-full border-2 text-xs font-bold group-data-[state=cancelled]/step:border-slate-400 group-data-[state=done]/step:border-green-500 group-data-[state=error]/step:border-red-500 group-data-[state=cancelled]/step:bg-slate-400 group-data-[state=done]/step:bg-green-500 group-data-[state=error]/step:bg-red-500 group-data-[state=cancelled]/step:text-white group-data-[state=done]/step:text-white group-data-[state=error]/step:text-white sm:h-8 sm:w-8 sm:text-sm">
                            <svg class="hidden h-3 w-3 group-data-[state=done]/step:block sm:h-4 sm:w-4" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"
                                stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 13l4 4L19 7" />
                            </svg>
                            <svg class="hidden h-3 w-3 group-data-[state=cancelled]/step:block group-data-[state=error]/step:block sm:h-4 sm:w-4"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M6 6l12 12M18 6L6 18" />
                            </svg>
                            <span class="hidden group-data-[state=upcoming]/step:inline">3</span>
                        </span>

                        <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">
                            {{ match ($application->status) {
                                'rejected' => 'Rejected',
                                'cancelled' => 'Cancelled',
                                default => 'Approved',
                            } }}
                        </p>
                        <p
                            class="text-(--gray-500) dark:text-(--gray-400) hidden text-[10px] font-normal sm:block md:text-xs">
                            {{ match ($application->status) {
                                'rejected' => 'See the reason below',
                                'cancelled' => 'Request cancelled',
                                default => 'Decision made',
                            } }}
                        </p>
                    </li>

                    {{-- Step 4: Blockchain (approved path only) --}}
                    @unless (in_array($application->status, ['rejected', 'cancelled'], true))
                        <li data-state="{{ $blockchainConfirmed ?? false ? 'done' : ($application->status === 'approved' ? 'current' : 'upcoming') }}"
                            @if (!($blockchainConfirmed ?? false) && $application->status === 'approved') aria-current="step" @endif
                            class="group/step data-[state=current]:text-(--gray-900) data-[state=done]:text-(--gray-900) data-[state=upcoming]:text-(--gray-500) dark:data-[state=current]:text-(--gray-50) dark:data-[state=done]:text-(--gray-50) dark:data-[state=upcoming]:text-(--gray-400) relative flex flex-1 flex-col items-center text-center">
                            <span
                                class="group-data-[state=upcoming]/step:border-(--gray-300) group-data-[state=upcoming]/step:bg-(--white) group-data-[state=upcoming]/step:text-(--gray-400) dark:group-data-[state=upcoming]/step:border-(--gray-600) dark:group-data-[state=upcoming]/step:bg-(--gray-800) relative z-10 flex h-6 w-6 items-center justify-center rounded-full border-2 text-xs font-bold group-data-[state=current]/step:border-blue-600 group-data-[state=done]/step:border-green-500 group-data-[state=current]/step:bg-blue-600 group-data-[state=done]/step:bg-green-500 group-data-[state=current]/step:text-white group-data-[state=done]/step:text-white group-data-[state=current]/step:ring-2 group-data-[state=current]/step:ring-blue-200 sm:h-8 sm:w-8 sm:text-sm sm:group-data-[state=current]/step:ring-4 dark:group-data-[state=current]/step:ring-blue-900">
                                <svg class="hidden h-3 w-3 group-data-[state=done]/step:block sm:h-4 sm:w-4"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M5 13l4 4L19 7" />
                                </svg>
                                <span
                                    class="absolute hidden h-full w-full animate-ping rounded-full bg-blue-400 opacity-40 group-data-[state=current]/step:inline-flex"
                                    aria-hidden="true"></span>
                                <span
                                    class="relative hidden h-1.5 w-1.5 rounded-full bg-white group-data-[state=current]/step:block sm:h-2.5 sm:w-2.5"></span>
                                <span class="hidden group-data-[state=upcoming]/step:inline">4</span>
                            </span>

                            <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight sm:text-xs md:text-sm">
                                {{ $replacement ? 'Replaced' : ($blockchainConfirmed ? 'Blockchain confirmed' : 'Authenticated') }}
                            </p>
                            <p
                                class="text-(--gray-500) dark:text-(--gray-400) hidden text-[10px] font-normal sm:block md:text-xs">
                                {{ $replacement ? $replacement->document_number : ($blockchainConfirmed ? ($application->paymentCleared() ? 'PDF ready to download' : 'Payment required') : 'Awaiting blockchain confirmation') }}
                            </p>
                        </li>
                    @endunless
                </ol>
            </nav>

            {{-- Resubmission banner --}}
            @if ($application->status === 'resubmission_required')
                <div
                    class="m-3 flex flex-wrap items-center justify-between gap-3 rounded-md bg-amber-50 px-3 py-3 text-amber-950 ring-1 ring-amber-200 sm:m-5 sm:gap-4 sm:rounded-lg sm:px-5 sm:py-4 dark:bg-amber-950/40 dark:text-amber-100 dark:ring-amber-800">
                    <div class="flex items-center gap-2 sm:gap-3">
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded bg-amber-500 text-white sm:h-9 sm:w-9 sm:rounded-md">
                            <svg class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 6v8M12 18h.01" />
                            </svg>
                        </span>
                        <div>
                            <p class="text-xs font-bold sm:text-sm">Action needed: update your application</p>
                            <p class="text-[11px] leading-4 opacity-80 sm:text-xs">The barangay asked for corrections.
                                Update the requested items and send it back for review.</p>
                        </div>
                    </div>

                    <a href="{{ route('citizen.resubmissions.edit', $application) }}"
                        class="inline-flex w-full items-center justify-center gap-2 rounded bg-blue-800 px-3 py-1.5 text-xs font-bold text-white hover:bg-blue-900 sm:w-auto sm:px-4 sm:py-2 sm:text-sm">
                        Resubmit </span>
                    </a>
                </div>
            @endif

            {{-- Approved banner --}}
            @if ($replacement)
                <p class="m-3 rounded-md bg-slate-100 p-3 text-sm sm:m-5 dark:bg-slate-800">
                    Replaced by document {{ $replacement->document_number }}.
                    <a href="{{ route('citizen.documents') }}" class="font-semibold underline">View documents</a>
                </p>
            @elseif ($application->status === 'approved' && $application->paymentCleared())
                <div
                    class="bg-(--blue-900) m-3 flex flex-wrap items-center justify-between gap-3 rounded-md px-3 py-3 text-white sm:m-5 sm:gap-4 sm:rounded-lg sm:px-5 sm:py-4">
                    <div class="flex items-center gap-2 sm:gap-3">
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded bg-white/10 sm:h-9 sm:w-9 sm:rounded-md">
                            <svg class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 13l4 4L19 7" />
                            </svg>
                        </span>
                        <div>
                            <p class="flex flex-wrap items-center gap-1.5 text-xs font-bold sm:gap-2 sm:text-sm">
                                Your {{ $documentTitle ?? 'certificate' }} PDF is
                                {{ $blockchainConfirmed ?? false ? 'ready' : 'being prepared' }}
                            </p>
                            <p class="text-[11px] leading-4 text-white/70 sm:text-xs">
                                @if ($blockchainConfirmed ?? false)
                                    Your request was approved. Your verifiable PDF certificate is now available on the
                                    Documents page.
                                @else
                                    Your request was approved. Your PDF will be available after blockchain confirmation.
                                @endif
                            </p>
                        </div>
                    </div>

                    @if ($blockchainConfirmed ?? false)
                        <a href="{{ route('citizen.documents') }}"
                            class="bg-(--celadon-500) text-(--blue-850) hover:bg-(--green-300) inline-flex w-full items-center justify-center gap-2 rounded px-3 py-1.5 text-xs font-bold sm:w-auto sm:px-4 sm:py-2 sm:text-sm">
                            View on Documents Page
                        </a>
                    @endif
                </div>
            @endif

            {{-- Main grid --}}
            <div class="grid lg:grid-cols-5">
                {{-- Details --}}
                <section class="lg:col-span-3">
                    <div class="border-(--gray-100) dark:border-(--gray-700) border-b px-3 py-4 sm:px-6 sm:py-4">
                        <div class="flex items-start justify-between gap-4">
                            <p
                                class="text-(--gray-500) dark:text-(--gray-400) text-[11px] font-semibold uppercase tracking-wider">
                                Reference number</p>
                            <div class="text-right">
                                <p
                                    class="text-(--gray-500) dark:text-(--gray-400) hidden text-[11px] font-semibold uppercase tracking-wider sm:block">
                                    Date submitted</p>
                                <p class="text-(--gray-900) dark:text-(--gray-50) font-mono text-xs sm:mt-1">
                                    {{ $application->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                                </p>
                            </div>
                        </div>

                        {{-- Reference: boxed on phones, inline on larger screens --}}
                        <div
                            class="border-(--gray-200) dark:border-(--gray-700) mt-3 flex items-center justify-between gap-2 rounded-md border px-3 py-2.5 sm:-mt-4 sm:justify-start sm:border-0 sm:p-0">
                            <span
                                class="text-(--gray-900) dark:text-(--gray-50) break-all font-mono text-xs font-bold sm:text-sm">{{ $application->reference_number }}</span>
                            <button type="button"
                                onclick="navigator.clipboard.writeText('{{ $application->reference_number }}'); this.querySelector('span').textContent = 'Copied';
                                         setTimeout(() => this.querySelector('span').textContent = 'Copy', 1500)"
                                class="border-(--gray-300) text-(--gray-700) hover:bg-(--gray-50) dark:border-(--gray-600) dark:text-(--gray-200) dark:hover:bg-(--gray-700) inline-flex shrink-0 items-center gap-1.5 rounded border px-2.5 py-1.5 text-xs font-semibold sm:px-2 sm:py-0.5">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="9" y="9" width="11" height="11" rx="2" />
                                    <path d="M5 15V6a2 2 0 0 1 2-2h9" />
                                </svg>
                                <span>Copy</span>
                            </button>
                        </div>
                    </div>

                    <dl class="px-3 sm:grid sm:grid-cols-2 sm:gap-x-6 sm:px-6 sm:py-3">
                        @if (filled($application->applicant_name))
                            <div
                                class="border-(--gray-100) dark:border-(--gray-700) flex items-center justify-between gap-4 border-b py-3 sm:flex-col sm:items-start">
                                <dt
                                    class="text-(--gray-500) dark:text-(--gray-400) text-xs sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider">
                                    Full name</dt>
                                <dd
                                    class="text-(--gray-900) dark:text-(--gray-50) text-right text-xs font-semibold sm:mt-1 sm:text-left sm:text-sm">
                                    {{ $application->applicant_name }}</dd>
                            </div>
                        @endif

                        @if (filled($application->age))
                            <div
                                class="border-(--gray-100) dark:border-(--gray-700) flex items-center justify-between gap-4 border-b py-3 sm:flex-col sm:items-start">
                                <dt
                                    class="text-(--gray-500) dark:text-(--gray-400) text-xs sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider">
                                    Age</dt>
                                <dd
                                    class="text-(--gray-900) dark:text-(--gray-50) text-right text-xs font-semibold sm:mt-1 sm:text-left sm:text-sm">
                                    {{ $application->age }}</dd>
                            </div>
                        @endif

                        @if (filled($application->purpose))
                            <div
                                class="border-(--gray-100) dark:border-(--gray-700) flex items-center justify-between gap-4 border-b py-3 sm:flex-col sm:items-start">
                                <dt
                                    class="text-(--gray-500) dark:text-(--gray-400) text-xs sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider">
                                    Purpose</dt>
                                <dd
                                    class="text-(--gray-900) dark:text-(--gray-50) text-right text-xs font-semibold sm:mt-1 sm:text-left sm:text-sm">
                                    <span
                                        class="border-(--gray-300) dark:border-(--gray-600) inline-block rounded-sm border px-2 py-0.5 text-xs font-medium">{{ $application->purpose }}</span>
                                </dd>
                            </div>
                        @endif

                        @if (filled($application->issuing_office ?? null))
                            <div
                                class="border-(--gray-100) dark:border-(--gray-700) flex items-center justify-between gap-4 border-b py-3 sm:flex-col sm:items-start">
                                <dt
                                    class="text-(--gray-500) dark:text-(--gray-400) text-xs sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider">
                                    Issuing office</dt>
                                <dd
                                    class="text-(--gray-900) dark:text-(--gray-50) text-right text-xs font-semibold sm:mt-1 sm:text-left sm:text-sm">
                                    {{ $application->issuing_office }}</dd>
                            </div>
                        @endif

                        @if (filled($application->address))
                            <div
                                class="border-(--gray-100) dark:border-(--gray-700) flex flex-col items-start gap-1 border-b py-3 sm:col-span-2">
                                <dt
                                    class="text-(--gray-500) dark:text-(--gray-400) text-xs sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider">
                                    Address</dt>
                                <dd
                                    class="text-(--gray-900) dark:text-(--gray-50) text-xs font-semibold sm:mt-1 sm:text-sm">
                                    {{ $application->address }}</dd>
                            </div>
                        @endif

                        @if (filled($application->cancellation_reason))
                            <div
                                class="border-(--gray-100) dark:border-(--gray-700) flex flex-col items-start gap-1 border-b py-3 sm:col-span-2">
                                <dt
                                    class="text-(--gray-500) dark:text-(--gray-400) text-xs sm:text-[11px] sm:font-semibold sm:uppercase sm:tracking-wider">
                                    Cancellation reason</dt>
                                <dd
                                    class="text-(--gray-900) dark:text-(--gray-50) text-xs font-semibold sm:mt-1 sm:text-sm">
                                    {{ $application->cancellation_reason }}</dd>
                            </div>
                        @endif

                        {{-- Phones only: the date also appears as a row --}}
                        <div class="flex items-center justify-between gap-4 py-3 sm:hidden">
                            <dt class="text-(--gray-500) dark:text-(--gray-400) text-xs">Date submitted</dt>
                            <dd class="text-(--gray-900) dark:text-(--gray-50) font-mono text-xs">
                                {{ $application->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                            </dd>
                        </div>
                    </dl>

                    @if ($application->status === 'rejected' && $application->rejection_reason)
                        <div
                            class="m-4 rounded-md border-l-4 border-red-500 bg-red-50 p-4 sm:m-5 sm:mx-6 dark:bg-red-950/40">
                            <p class="text-sm font-semibold text-red-900 dark:text-red-200">Reason for rejection</p>
                            <p class="mt-1 text-sm leading-6 text-red-800 dark:text-red-300">
                                {{ $application->rejection_reason }}</p>
                        </div>
                    @endif
                </section>

                {{-- Messages --}}
                @if ($ticket)
                    <section
                        class="border-(--gray-100) dark:border-(--gray-700) flex flex-col border-t lg:col-span-2 lg:border-l lg:border-t-0">
                        <div
                            class="border-(--gray-100) dark:border-(--gray-700) flex items-center justify-between gap-3 border-b px-3 py-3.5 sm:px-5 sm:py-4">
                            <h2 class="text-(--gray-900) dark:text-(--gray-50) text-sm font-semibold">Latest messages</h2>
                            <span
                                class="text-(--gray-500) dark:text-(--gray-400) text-[11px] font-semibold uppercase tracking-wider sm:hidden">{{ count($recentMessages) }}
                                {{ Str::plural('update', count($recentMessages)) }}</span>
                            <a href="{{ route('citizen.tickets.show', $application) }}"
                                @class([
                                    'dark:text-(--blue-300) text-xs font-semibold text-[#17325c] underline hover:no-underline',
                                    'hidden sm:inline' => !$ticketClosed,
                                ])>{{ $ticketClosed ? 'Ticket history' : 'Open ticket' }}</a>
                        </div>

                        <ul class="flex-1 space-y-5 px-3 py-4 text-xs sm:space-y-6 sm:px-5 sm:py-5 sm:text-sm">
                            @foreach ($recentMessages as $message)
                                <li class="relative pl-6 sm:pl-7">
                                    @if ($loop->last)
                                        <span class="absolute left-0 top-1 h-2.5 w-2.5 rounded-full bg-green-500"
                                            aria-hidden="true"></span>
                                    @else
                                        <span class="bg-(--gray-400) absolute left-0 top-1 h-2.5 w-2.5 rounded-full"
                                            aria-hidden="true"></span>
                                        <span
                                            class="bg-(--gray-200) dark:bg-(--gray-700) absolute left-1 top-4 h-[calc(100%+1rem)] w-px sm:h-[calc(100%+1.25rem)]"
                                            aria-hidden="true"></span>
                                    @endif

                                    <div class="flex items-center justify-between gap-2">
                                        <p
                                            class="text-(--gray-500) dark:text-(--gray-400) text-[11px] font-semibold uppercase tracking-wider">
                                            {{ $message->type ?? 'Update' }}</p>
                                        <p class="text-(--gray-500) dark:text-(--gray-400) font-mono text-[11px]">
                                            {{ $message->created_at->timezone(config('app.timezone'))->format('M j, g:i A') }}
                                        </p>
                                    </div>
                                    <p class="text-(--gray-800) dark:text-(--gray-100) mt-1.5 leading-5 sm:leading-6">
                                        {{ Str::limit($message->body, 120) }}</p>
                                </li>
                            @endforeach
                        </ul>

                        <div
                            class="border-(--gray-100) dark:border-(--gray-700) flex items-center justify-between gap-3 border-t px-3 py-3.5 sm:px-5 sm:py-4">
                            <div>
                                <p class="text-(--gray-900) dark:text-(--gray-50) text-xs font-semibold">
                                    {{ $ticketClosed ? 'This application ticket is closed.' : 'Need assistance?' }}
                                </p>
                                <p class="text-(--gray-500) dark:text-(--gray-400) text-xs">
                                    {{ $ticketClosed ? 'You can send a help request for any further concerns.' : 'Check your request support ticket.' }}
                                </p>
                            </div>
                            <a href="{{ $ticketClosed ? route('citizen.help.create', ['application' => $application->reference_number]) : route('citizen.tickets.show', $application) }}"
                                class="border-(--gray-300) bg-(--white) text-(--gray-800) hover:bg-(--gray-50) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-100) dark:hover:bg-(--gray-700) inline-flex shrink-0 items-center gap-1.5 rounded border px-2.5 py-1.5 text-xs font-semibold sm:gap-2 sm:px-4 sm:py-2 sm:text-sm">
                                {{ $ticketClosed ? 'Request Help' : 'View Ticket' }}
                            </a>
                        </div>
                    </section>
                @endif
            </div>
        </div>{{-- /single card --}}

        {{-- Cancel --}}
        @if ($directOwner && $application->isCancellable())
            <details @if ($errors->any()) open @endif
                class="border-(--gray-200) bg-(--white) dark:border-(--gray-700) dark:bg-(--blue-870) group rounded-lg border shadow-sm">
                <summary
                    class="flex cursor-pointer list-none items-center justify-between px-3 py-3.5 text-xs font-semibold text-red-700 sm:px-6 sm:py-4 sm:text-sm dark:text-red-400">
                    Cancel application
                    <svg class="h-4 w-4 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                        aria-hidden="true">
                        <path d="M6 9l6 6 6-6" />
                    </svg>
                </summary>

                <div class="border-(--gray-100) dark:border-(--gray-700) border-t px-3 py-4 sm:px-6 sm:py-5">
                    <p class="text-(--gray-600) dark:text-(--gray-300) text-xs leading-5 sm:text-sm sm:leading-6">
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
                            class="border-(--gray-300) bg-(--white) text-(--gray-900) placeholder:text-(--gray-400) dark:border-(--gray-600) dark:bg-(--gray-900) dark:text-(--gray-50) block w-full rounded-md border p-2.5 text-xs outline-none focus:border-red-500 focus:ring-2 focus:ring-red-500/20 sm:p-3 sm:text-sm">{{ old('cancellation_reason') }}</textarea>
                        <button
                            class="rounded-md bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600 sm:px-5 sm:py-2.5 sm:text-sm">
                            Cancel application
                        </button>
                    </form>
                </div>
            </details>
        @endif
    </div>

    @if (!$ticketClosed)
        <x-partials.citizen-notice title="Need help with a request?" button-text="Submit a help request" :url="route('citizen.help.index')">
            Contact your barangay office to confirm current requirements and processing times.
        </x-partials.citizen-notice>
    @endif
@endsection
@section('hide_footer', true)
