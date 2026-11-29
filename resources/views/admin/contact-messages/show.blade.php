@extends('layouts.admin')

@section('title', 'Website Inquiry')

@section('content')
    @php
        // Optional: controller may pass $inquiries (latest first). Falls back to just this ticket.
        $tickets = isset($inquiries) ? $inquiries : collect([$contactMessage]);
        $tz = config('app.timezone');
        $lastDay = null;

        $fullName = trim($contactMessage->first_name . ' ' . $contactMessage->last_name);
        $initialsOfTicket = fn ($t) => strtoupper(mb_substr($t->first_name, 0, 1) . mb_substr($t->last_name, 0, 1));
        $dayLabel = function ($date) {
            return $date->isToday() ? 'Today' : ($date->isYesterday() ? 'Yesterday' : $date->format('M j, Y'));
        };

        $headerOpen = ($contactMessage->replies_count ?? $contactMessage->replies->count()) ? false : true;
    @endphp

    <div class="space-y-4">
        @if (session('success'))
            <div role="status" class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">
                {{ session('error') }}
            </div>
        @endif

        <div class="flex min-h-150 overflow-hidden rounded-md border border-slate-200 bg-white dark:border-slate-800 dark:bg-[#0a0e1a] lg:h-[calc(100vh-10rem)]">

            {{-- ============ LEFT: ticket list ============ --}}
            <aside class="hidden w-88 shrink-0 flex-col border-r border-slate-200 dark:border-slate-800 md:flex xl:w-96">
                <div class="flex h-14 items-center gap-2 px-4">
                    <a href="{{ route('admin.contact-messages.index', ['communications_tab' => 'inquiries']) }}"
                        aria-label="Back to Website Inquiries"
                        class="-ml-2 grid size-8 shrink-0 place-items-center rounded-sm text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5">
                        <svg class="block size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m15 18-6-6 6-6" />
                        </svg>
                    </a>
                    <h2 class="text-base font-semibold leading-none text-slate-900 dark:text-slate-100">Website Inquiries</h2>
                    <span
                        class="ml-auto grid size-6 place-items-center rounded-md border border-slate-200 bg-slate-50 text-xs font-medium leading-none tabular-nums text-slate-600 dark:border-slate-700 dark:bg-slate-800/50 dark:text-slate-300">
                        {{ $tickets->count() }}
                    </span>
                </div>

                <div class="px-4 pb-3">
                    <label for="ticket-search" class="sr-only">Search tickets</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8" />
                            <path d="m21 21-4.3-4.3" />
                        </svg>
                        <input id="ticket-search" type="search" placeholder="Search tickets"
                            class="block w-full rounded-md border border-slate-200 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20 dark:border-slate-700 dark:bg-[#0a0e1a] dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500/30">
                    </div>
                </div>

                <ul id="ticket-list" class="min-h-0 flex-1 divide-y divide-slate-100 overflow-y-auto border-t border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                    @foreach ($tickets as $ticket)
                        @php
                            $isActive = $ticket->id === $contactMessage->id;
                            $isOpen = $ticket->replies_count ?? $ticket->replies->count() ? false : true;
                        @endphp
                        <li data-ticket-item
                            data-search="{{ strtolower($ticket->first_name . ' ' . $ticket->last_name . ' ' . $ticket->subject . ' ' . $ticket->body . ' inquiry #' . $ticket->id) }}">
                            <a href="{{ route('admin.contact-messages.show', $ticket) }}"
                                @if ($isActive) aria-current="page" @endif
                                @class([
                                    'flex items-start gap-3 px-4 py-3.5 transition',
                                    'bg-slate-100 dark:bg-slate-800/60' => $isActive,
                                    'hover:bg-slate-50 dark:hover:bg-white/5' => !$isActive,
                                ])>
                                <span class="grid size-9 shrink-0 place-items-center rounded-md border border-slate-200 bg-white text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-[#0a0e1a] dark:text-slate-200">
                                    {{ $initialsOfTicket($ticket) }}
                                </span>

                                <span class="min-w-0 flex-1">
                                    <span class="flex items-center justify-between gap-2">
                                        <span class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
                                            {{ $ticket->first_name }} {{ $ticket->last_name }}
                                        </span>
                                        <span class="shrink-0 font-mono text-[11px] text-slate-400 dark:text-slate-500">
                                            {{ $ticket->created_at->diffForHumans(null, true, true) }}
                                        </span>
                                    </span>

                                    <span class="block truncate text-sm text-slate-500 dark:text-slate-400">{{ $ticket->subject }}</span>

                                    <span class="mt-1.5 flex items-center gap-2 text-[11px]">
                                        <span class="truncate font-mono text-slate-400 dark:text-slate-500">Inquiry #{{ $ticket->id }}</span>
                                        @if ($isOpen)
                                            <span class="ml-auto inline-flex shrink-0 items-center gap-1.5 font-medium text-emerald-600 dark:text-emerald-400">
                                                <span class="size-1.5 rounded-full bg-emerald-400"></span> Open
                                            </span>
                                        @else
                                            <span class="ml-auto inline-flex shrink-0 items-center gap-1.5 font-medium text-blue-600 dark:text-blue-400">
                                                <span class="size-1.5 rounded-full bg-blue-400"></span> Replied
                                            </span>
                                        @endif
                                    </span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </aside>

            {{-- ============ RIGHT: conversation + reply ============ --}}
            <section class="flex min-w-0 flex-1 flex-col">

                {{-- Mobile back link --}}
                <a href="{{ route('admin.contact-messages.index', ['communications_tab' => 'inquiries']) }}"
                    class="flex items-center gap-2 border-b border-slate-200 px-4 py-3 text-sm font-semibold text-blue-700 hover:underline dark:border-slate-800 dark:text-blue-300 md:hidden">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m15 18-6-6 6-6" />
                    </svg>
                    Back to Communications Management
                </a>

                {{-- Ticket header --}}
                <div class="flex items-center gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <span class="grid size-9 shrink-0 place-items-center rounded-md border border-slate-200 bg-white text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-[#0a0e1a] dark:text-slate-200">
                        {{ $initialsOfTicket($contactMessage) }}
                    </span>
                    <div class="min-w-0">
                        <h1 class="truncate font-mono text-sm font-bold text-slate-900 dark:text-slate-100">
                            Inquiry #{{ $contactMessage->id }}
                        </h1>
                        <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                            {{ $fullName }} · {{ $contactMessage->email }}
                            ·
                            <span @class([
                                'inline-flex items-center gap-1.5 font-medium',
                                'text-emerald-600 dark:text-emerald-400' => $headerOpen,
                                'text-blue-600 dark:text-blue-400' => !$headerOpen,
                            ])>
                                <span @class([
                                    'size-1.5 rounded-full',
                                    'bg-emerald-400' => $headerOpen,
                                    'bg-blue-400' => !$headerOpen,
                                ])></span>
                                {{ $headerOpen ? 'Open' : 'Replied' }}
                            </span>
                        </p>
                    </div>
                </div>

                {{-- Email header fields --}}
                <header class="space-y-2 border-b border-slate-200 px-4 py-3 text-sm dark:border-slate-800 sm:px-6">
                    <div class="flex items-center gap-4">
                        <span class="w-14 text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">From</span>
                        <span class="inline-flex items-center gap-2 rounded-md border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-800 dark:border-slate-700 dark:text-slate-100">
                            <span class="grid size-5 place-items-center rounded-sm bg-blue-600 text-[10px] text-white">
                                {{ strtoupper(mb_substr(auth()->user()->name ?? 'S', 0, 1)) }}
                            </span>
                            {{ auth()->user()->name ?? 'Staff' }}
                        </span>
                    </div>
                    <div class="flex items-center gap-4">
                        <span class="w-14 text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">To</span>
                        <a class="min-w-0 truncate text-slate-700 underline-offset-2 hover:underline dark:text-slate-300"
                            href="mailto:{{ $contactMessage->email }}">{{ $contactMessage->email }}</a>
                    </div>
                    <div class="flex items-center gap-4">
                        <span class="w-14 text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Subject</span>
                        <span class="min-w-0 truncate text-slate-700 dark:text-slate-300">Re: {{ $contactMessage->subject }}</span>
                    </div>
                </header>

                {{-- Thread --}}
                <div id="thread" class="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-6 sm:px-6">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        {{ $contactMessage->service }}
                    </p>

                    {{-- Original message --}}
                    @php
                        $firstAt = $contactMessage->created_at->timezone($tz);
                        $firstDay = $firstAt->format('Y-m-d');
                    @endphp
                    @if ($firstDay !== $lastDay)
                        @php $lastDay = $firstDay; @endphp
                        <div class="flex justify-center py-1" role="separator">
                            <span class="rounded-sm border border-slate-200 px-2 py-0.5 font-mono text-[11px] uppercase tracking-wider text-slate-500 dark:border-slate-700 dark:text-slate-400">
                                {{ $dayLabel($firstAt) }}
                            </span>
                        </div>
                    @endif

                    <article class="flex flex-col items-start">
                        <p class="mb-1.5 flex items-center gap-1.5 text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">
                            <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $fullName }}</span>
                            <span aria-hidden="true">·</span>
                            <time datetime="{{ $contactMessage->created_at->toIso8601String() }}">{{ $firstAt->format('g:i A') }}</time>
                        </p>
                        <div class="max-w-[85%] rounded-md bg-slate-100 px-3.5 py-2.5 text-sm text-slate-800 dark:bg-slate-800 dark:text-slate-100 sm:max-w-[70%]">
                            <p class="whitespace-pre-line wrap-break-word leading-6">{{ $contactMessage->body }}</p>
                        </div>
                    </article>

                    {{-- Replies --}}
                    @if ($replies->hasPages())
                        <x-tables.pager :paginator="$replies" :per-page-options="[]" previous-label="Newer replies" next-label="Older replies" />
                    @endif

                    @forelse ($replies as $reply)
                        @php
                            $replyAt = $reply->created_at->timezone($tz);
                            $replyDay = $replyAt->format('Y-m-d');
                        @endphp
                        @if ($replyDay !== $lastDay)
                            @php $lastDay = $replyDay; @endphp
                            <div class="flex justify-center py-1" role="separator">
                                <span class="rounded-sm border border-slate-200 px-2 py-0.5 font-mono text-[11px] uppercase tracking-wider text-slate-500 dark:border-slate-700 dark:text-slate-400">
                                    {{ $dayLabel($replyAt) }}
                                </span>
                            </div>
                        @endif

                        <article class="flex flex-col items-end">
                            <p class="mb-1.5 flex items-center gap-1.5 text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $reply->user?->name ?? 'Former staff member' }}</span>
                                <span aria-hidden="true">·</span>
                                <time datetime="{{ $reply->created_at->toIso8601String() }}">Emailed {{ $replyAt->format('g:i A') }}</time>
                            </p>
                            <div class="max-w-[85%] rounded-md bg-blue-600 px-3.5 py-2.5 text-sm text-white sm:max-w-[70%]">
                                <p class="whitespace-pre-line wrap-break-word leading-6">{{ $reply->body }}</p>
                            </div>
                        </article>
                    @empty
                        <p class="mx-auto w-fit max-w-[90%] rounded-md border border-dashed border-slate-300 px-4 py-2 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400">
                            No replies have been sent.
                        </p>
                    @endforelse
                </div>

                {{-- Composer --}}
                <form method="POST" action="{{ route('admin.contact-messages.reply', $contactMessage) }}"
                    class="border-t border-slate-200 p-3 dark:border-slate-800">
                    @csrf

                    <x-feedbacks.form-errors />

                    <div class="flex items-end gap-3">
                        <div class="flex-1">
                            <label for="body" class="sr-only">Reply by email to {{ $contactMessage->email }}</label>
                            <textarea id="body" name="body" rows="2" maxlength="5000" required
                                class="block max-h-40 w-full resize-y rounded-md border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20 dark:border-slate-700 dark:bg-[#0a0e1a] dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500/30"
                                placeholder="Type your message...">{{ old('body') }}</textarea>
                            @error('body')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit" aria-label="Send reply by email" title="Send reply by email"
                            class="grid size-11 shrink-0 place-items-center rounded-md bg-blue-600 text-white transition hover:bg-blue-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M22 2 11 13" />
                                <path d="M22 2 15 22l-4-9-9-4 20-7Z" />
                            </svg>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>

    <script>
        (function () {
            const thread = document.getElementById('thread');
            if (thread) thread.scrollTop = thread.scrollHeight;

            const search = document.getElementById('ticket-search');
            if (!search) return;
            search.addEventListener('input', function () {
                const q = search.value.trim().toLowerCase();
                document.querySelectorAll('[data-ticket-item]').forEach(function (li) {
                    li.hidden = q !== '' && !li.dataset.search.includes(q);
                });
            });
        })();
    </script>
@endsection