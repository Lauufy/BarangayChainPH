@extends('layouts.admin')

@section('title', 'Ticket')

@section('content')
    @php
        $isOpen = $ticket->status === 'open';
        $lastDay = null;
        $initialsOf = fn ($name) => Str::of($name ?: '?')->trim()->explode(' ')->filter()->map(fn ($p) => Str::substr($p, 0, 1))->take(2)->join('');
    @endphp

    {{-- Adjust 8rem to the height of your admin top bar and page padding. --}}
    <div
        class="flex h-[calc(100vh-8rem)] min-h-136 overflow-hidden rounded-md border border-slate-200 bg-white dark:border-slate-800 dark:bg-[#0a0e1a]">

        {{-- LEFT: ticket list. #ticket-list is refreshed by the polling script. --}}
        <aside
            class="hidden w-88 shrink-0 flex-col border-r border-slate-200 dark:border-slate-800 lg:flex xl:w-96">
            <div class="flex h-14 items-center gap-2 px-4">
                <a href="{{ route('admin.tickets.index') }}" aria-label="Back to tickets"
                    class="-ml-2 grid size-8 shrink-0 place-items-center rounded-sm text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5">
                    <svg class="block size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m15 18-6-6 6-6" />
                    </svg>
                </a>
                <h2 class="text-base font-semibold leading-none text-slate-900 dark:text-slate-100">Tickets</h2>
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

            {{-- Type tabs: All / Permits / Inquiries --}}
            <div class="px-4 pb-3">
                <div role="tablist" aria-label="Ticket type"
                    class="grid grid-cols-3 rounded-md border border-slate-200 p-0.5 text-sm dark:border-slate-700">
                    @foreach (['all' => 'All', 'permit' => 'Permits', 'help' => 'Help Tickets'] as $key => $label)
                        <button type="button" role="tab" data-type-tab="{{ $key }}"
                            aria-selected="{{ $key === 'all' ? 'true' : 'false' }}"
                            class="rounded-sm py-1.5 font-medium text-slate-500 transition hover:text-slate-900 aria-selected:bg-slate-100 aria-selected:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100 dark:aria-selected:bg-slate-800 dark:aria-selected:text-slate-100">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            <nav id="ticket-list" aria-label="Tickets"
                class="min-h-0 flex-1 divide-y divide-slate-100 overflow-y-auto border-t border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                @forelse ($tickets as $item)
                    @php
                        $itemOpen = $item->status === 'open';
                        $active = $item->is($ticket);
                        $last = $item->latestMessage;
                        $when = ($last?->created_at ?? $item->updated_at)?->timezone(config('app.timezone'));
                    @endphp

                    <a href="{{ route('admin.tickets.show', $item) }}"
                        data-search="{{ Str::lower($item->reference() . ' ' . $item->citizenName()) }}"
                        data-type="{{ $item->service_request_id ? 'permit' : 'help' }}"
                        @if ($active) aria-current="page" @endif
                        @class([
                            'flex items-start gap-3 px-4 py-3.5 transition',
                            'bg-slate-100 dark:bg-slate-800/60' => $active,
                            'hover:bg-slate-50 dark:hover:bg-white/5' => !$active,
                        ])>
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-md border border-slate-200 bg-white text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-[#0a0e1a] dark:text-slate-200">
                            {{ $initialsOf($item->citizenName()) }}
                        </span>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
                                    {{ $item->citizenName() }}
                                </p>
                                <span class="shrink-0 font-mono text-[11px] text-slate-400 dark:text-slate-500">
                                    {{ $when?->diffForHumans(null, true, true) }}
                                </span>
                            </div>

                            <p class="truncate text-sm text-slate-500 dark:text-slate-400">
                                {{ $last?->body ?: ($last?->attachment_name ?? 'No messages yet') }}
                            </p>

                            <div class="mt-1.5 flex items-center gap-2 text-[11px]">
                                <span class="truncate font-mono text-slate-400 dark:text-slate-500">
                                    {{ $item->reference() }}
                                </span>
                                <span @class([
                                    'ml-auto inline-flex shrink-0 items-center gap-1.5 font-medium',
                                    'text-emerald-600 dark:text-emerald-400' => $itemOpen,
                                    'text-slate-500 dark:text-slate-400' => !$itemOpen,
                                ])>
                                    <span @class([
                                        'size-1.5 rounded-full',
                                        'bg-emerald-400' => $itemOpen,
                                        'bg-slate-500' => !$itemOpen,
                                    ])></span>
                                    {{ $itemOpen ? 'Open' : 'Closed' }}
                                </span>
                            </div>
                        </div>
                    </a>
                @empty
                    <p class="px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400">No tickets yet.</p>
                @endforelse

                <p id="ticket-no-match" hidden
                    class="px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                    No tickets match your search.
                </p>
            </nav>
        </aside>

        {{-- RIGHT: conversation --}}
        <section class="flex min-w-0 flex-1 flex-col">

            {{-- Header --}}
            <div
                class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                <div class="flex min-w-0 items-center gap-3">
                    <a href="{{ route('admin.tickets.index') }}" aria-label="Back to tickets"
                        class="grid size-8 shrink-0 place-items-center rounded-sm text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5 lg:hidden">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m15 18-6-6 6-6" />
                        </svg>
                    </a>

                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-md border border-slate-200 bg-white text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-[#0a0e1a] dark:text-slate-200">
                        {{ $initialsOf($ticket->citizenName()) }}
                    </span>

                    <div class="min-w-0">
                        <h1 class="truncate font-mono text-sm font-bold text-slate-900 dark:text-slate-100">
                            {{ $ticket->reference() }}
                        </h1>
                        <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                            {{ $ticket->citizenName() }}
                            @if ($ticket->user?->email)
                                · {{ $ticket->user->email }}
                            @endif
                            ·
                            <span @class([
                                'inline-flex items-center gap-1.5 font-medium',
                                'text-emerald-600 dark:text-emerald-400' => $isOpen,
                                'text-slate-500 dark:text-slate-400' => !$isOpen,
                            ])>
                                <span @class([
                                    'size-1.5 rounded-full',
                                    'bg-emerald-400' => $isOpen,
                                    'bg-slate-500' => !$isOpen,
                                ])></span>
                                {{ $isOpen ? 'Open' : 'Closed' }}
                            </span>
                        </p>
                    </div>
                </div>

                @if ($ticket->service_request_id)
                    <a href="{{ route('admin.permits.show', $ticket->serviceRequest) }}"
                        class="inline-flex shrink-0 items-center rounded-md border border-slate-200 px-3 py-1.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-white/5">
                        View request
                    </a>
                @endif
            </div>

            {{-- Messages. #messages is the polling target. --}}
            <div class="relative min-h-0 flex-1">
                <div id="messages" role="log" aria-live="polite" aria-label="Ticket conversation"
                    class="h-full space-y-4 overflow-y-auto scroll-smooth px-4 py-6 sm:px-6">

                    @forelse ($messages as $message)
                        @php
                            $at = $message->created_at->timezone(config('app.timezone'));
                            $day = $at->format('Y-m-d');
                        @endphp

                        {{-- Date separator when the day changes. --}}
                        @if ($day !== $lastDay)
                            @php $lastDay = $day; @endphp
                            <div class="flex justify-center py-1" role="separator">
                                <span
                                    class="rounded-sm border border-slate-200 px-2 py-0.5 font-mono text-[11px] uppercase tracking-wider text-slate-500 dark:border-slate-700 dark:text-slate-400">
                                    {{ $at->isToday() ? 'Today' : ($at->isYesterday() ? 'Yesterday' : $at->format('M j, Y')) }}
                                </span>
                            </div>
                        @endif

                        @if ($message->is_system)
                            {{-- Automatic message from the system --}}
                            <p
                                class="mx-auto w-fit max-w-[90%] rounded-md border border-slate-200 px-4 py-2 text-center text-sm text-slate-700 dark:border-slate-700 dark:text-slate-200">
                                {{ $message->body }}
                            </p>
                        @else
                            @php
                                $fromCitizen = $ticket->user_id !== null && $message->user_id === $ticket->user_id;
                                $senderName = $fromCitizen
                                    ? $ticket->citizenName()
                                    : $message->user?->name ?? 'Former account';
                                // Image with no text: show it with a thin colored frame
                                $imageOnly = $message->attachment_path && $message->imageContentType() && blank($message->body);
                            @endphp

                            <div @class(['flex flex-col', 'items-start' => $fromCitizen, 'items-end' => !$fromCitizen])>
                                <p
                                    class="mb-1.5 flex items-center gap-1.5 text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                    <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $senderName }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ $at->format('g:i A') }}</span>
                                </p>

                                <div @class([
                                    'max-w-[85%] rounded-md text-sm sm:max-w-[70%]',
                                    'p-1.5' => $imageOnly,
                                    'px-3.5 py-2.5' => !$imageOnly,
                                    'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-100' => $fromCitizen,
                                    'bg-blue-600 text-white' => !$fromCitizen,
                                ])>
                                    @if (filled($message->body))
                                        <p class="wrap-break-word whitespace-pre-line">{{ $message->body }}</p>
                                    @endif
                                    <x-tickets.attachment :message="$message" />
                                </div>
                            </div>
                        @endif
                    @empty
                        <div class="grid place-items-center py-10 text-center">
                            <p class="text-sm font-medium text-slate-700 dark:text-slate-200">No messages yet</p>
                            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Replies will appear here.</p>
                        </div>
                    @endforelse
                </div>

                {{-- Shown when new messages arrive while the reader has scrolled up. --}}
                <button type="button" id="new-messages" hidden
                    class="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-md bg-blue-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-lg transition hover:bg-blue-500">
                    New messages ↓
                </button>
                <div data-message-pagination>
                    @if ($messages->hasPages())
                        <x-tables.pager :paginator="$messages" :per-page-options="[]" previous-label="Newer messages" next-label="Older messages" />
                    @endif
                </div>
            </div>

            {{-- Composer while open, closed notice otherwise. --}}
            @if ($isOpen)
                <div class="border-t border-slate-200 p-3 dark:border-slate-800">
                    <x-tickets.composer :action="route('admin.tickets.reply', $ticket)" />
                </div>
            @else
                <p
                    class="border-t border-slate-200 px-4 py-3 text-center text-sm text-slate-500 dark:border-slate-800 dark:text-slate-400">
                    This ticket is closed.
                </p>
            @endif
        </section>
    </div>

    <script>
        (() => {
            const box = document.getElementById('messages');
            const pill = document.getElementById('new-messages');
            const list = document.getElementById('ticket-list');
            const search = document.getElementById('ticket-search');

            const isAtBottom = () => box.scrollHeight - box.scrollTop - box.clientHeight < 60;
            const toBottom = (smooth = false) => box.scrollTo({
                top: box.scrollHeight,
                behavior: smooth ? 'smooth' : 'auto'
            });

            // Jump to the latest message on load without animating.
            box.style.scrollBehavior = 'auto';
            toBottom();
            box.style.scrollBehavior = '';

            // Keep the active ticket visible in the list.
            list.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest' });

            pill.addEventListener('click', () => {
                toBottom(true);
                pill.hidden = true;
            });
            box.addEventListener('scroll', () => {
                if (isAtBottom()) pill.hidden = true;
            });

            // Search + type tabs: filters as you type or switch tabs, and again after each refresh.
            let typeFilter = 'all';

            const applyFilter = () => {
                const q = search.value.trim().toLowerCase();
                let shown = 0;
                list.querySelectorAll('[data-search]').forEach((el) => {
                    const match = (!q || el.dataset.search.includes(q)) &&
                        (typeFilter === 'all' || el.dataset.type === typeFilter);
                    el.hidden = !match;
                    if (match) shown++;
                });
                const noMatchEl = document.getElementById('ticket-no-match');
                if (noMatchEl) noMatchEl.hidden = shown > 0 || !list.querySelector('[data-search]');
            };
            search.addEventListener('input', applyFilter);

            document.querySelectorAll('[data-type-tab]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    typeFilter = btn.dataset.typeTab;
                    document.querySelectorAll('[data-type-tab]').forEach((b) =>
                        b.setAttribute('aria-selected', b === btn ? 'true' : 'false'));
                    applyFilter();
                });
            });

            // Every 5 seconds, fetch this page again and swap the message list and the ticket list.
            setInterval(async () => {
                if (document.hidden) return;

                try {
                    const html = await (await fetch(location.href, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })).text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');

                    const freshList = doc.getElementById('ticket-list');
                    if (freshList && freshList.innerHTML !== list.innerHTML) {
                        const listScroll = list.scrollTop;
                        list.innerHTML = freshList.innerHTML;
                        list.scrollTop = listScroll;
                        applyFilter();
                    }

                    const freshPagination = doc.querySelector('[data-message-pagination]');
                    const pagination = document.querySelector('[data-message-pagination]');
                    if (freshPagination && pagination && freshPagination.innerHTML !== pagination.innerHTML) {
                        pagination.innerHTML = freshPagination.innerHTML;
                    }

                    const fresh = doc.getElementById('messages');
                    if (!fresh || fresh.innerHTML === box.innerHTML) return;

                    const stick = isAtBottom();
                    const previous = box.scrollTop;
                    box.innerHTML = fresh.innerHTML;

                    if (stick) {
                        toBottom();
                    } else {
                        box.scrollTop = previous; // keep the reader's place
                        pill.hidden = false;
                    }
                } catch (e) {
                    // network problem: try again on the next round
                }
            }, 5000);
        })();
    </script>
@endsection
