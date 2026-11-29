@extends('layouts.citizen')

@section('title', 'Ticket')
@section('back_url', route('citizen.applications'))
@section('back_title', 'Tickets')

@section('content')
    @php
        $list = $messages->getCollection()->values();
        $at = fn($m) => $m->created_at->timezone(config('app.timezone'));
        $dayLabel = fn($d) => $d->isToday() ? 'Today' : ($d->isYesterday() ? 'Yesterday' : $d->format('M j, Y'));
        $backRoute = route($application ? 'citizen.applications' : 'citizen.help.tickets');
        $isOpen = $ticket->status === 'open';
        $category = $ticket->category ?? ($application ? 'Application' : 'General');
        $opened = $ticket->created_at->timezone(config('app.timezone'));
        $details = $ticket->details ?? $list->first(fn($m) => !$m->is_system && filled($m->body))?->body;

        // Shared look (same tokens as the review page)
        $muted = 'text-(--gray-500) dark:text-(--gray-400)';
        $label = 'font-mono text-(length:--fs-2xs) uppercase ' . $muted;
        $divider = 'border-(--gray-200) dark:border-(--gray-700)';
        $btn = 'inline-flex h-(--btn) items-center justify-center rounded-md border px-[1.1em] text-(length:--fs-sm) font-semibold whitespace-nowrap transition focus-visible:outline-none focus-visible:ring-2';
        $btnGhost = $btn . ' border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)';
    @endphp

    {{-- Fluid scale: text, spacing and controls grow/shrink smoothly with the screen width.
         Change a value here and the whole page (including the composer) follows. --}}
    <style>
        .ticket-fluid {
            --fs-2xs: clamp(0.625rem, 0.58rem + 0.2vw, 0.75rem);
            --fs-xs: clamp(0.6875rem, 0.64rem + 0.25vw, 0.8125rem);
            --fs-sm: clamp(0.75rem, 0.7rem + 0.3vw, 0.9375rem);
            --fs-base: clamp(0.875rem, 0.82rem + 0.3vw, 1.0625rem);
            --sp: clamp(0.625rem, 0.45rem + 0.9vw, 1.25rem);
            --gap: clamp(0.5rem, 0.38rem + 0.6vw, 1rem);
            --btn: clamp(2rem, 1.8rem + 0.8vw, 2.75rem);
            --ctl: clamp(2.5rem, 2.2rem + 1vw, 3.25rem);
            --avatar: clamp(1.5rem, 1.3rem + 0.9vw, 2.5rem);
        }
    </style>

    <div class="w-full">
        {{-- Chat --}}
        <section
            class="ticket-fluid bg-(--white) ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700) flex h-[calc(100dvh-var(--header-h,4.5rem)-var(--page-py,1.5rem)*2)] min-h-[clamp(26rem,60vh,40rem)] flex-col overflow-hidden rounded-lg shadow-sm ring-1">
            <div id="messages"
                class="min-h-0 flex-1 bg-(--gray-50) dark:bg-(--gray-900) overflow-y-auto overscroll-contain p-(--sp)">

                {{-- Ticket summary card: status row on top, request details below --}}
                <div class="{{ $divider }} bg-(--white) dark:bg-(--gray-800) overflow-hidden rounded-lg border">
                    {{-- Status + actions --}}
                    <div class="flex items-center justify-between gap-(--gap) p-(--sp)">
                        <span @class([
                            'inline-flex h-(--btn) items-center gap-[0.5em] rounded-md border border-transparent px-[0.9em] text-(length:--fs-sm) font-semibold capitalize ring-1',
                            'bg-green-50 text-green-800 ring-green-200 dark:bg-green-900/30 dark:text-green-300 dark:ring-green-800' => $isOpen,
                            'bg-slate-100 text-slate-700 ring-slate-200 dark:bg-slate-700 dark:text-slate-200 dark:ring-slate-600' => !$isOpen,
                        ])>
                            <span @class(['size-[0.55em] rounded-full', 'bg-green-500' => $isOpen, 'bg-slate-400' => !$isOpen]) aria-hidden="true"></span>
                            {{ $ticket->status }}
                        </span>

                        <div class="flex flex-wrap items-center justify-end gap-[calc(var(--gap)*0.6)]">
                            {{-- Needs a route: citizen.help.resolve (POST). Hidden until it exists. --}}
                            @if ($isOpen && !$application && Route::has('citizen.help.resolve'))
                                <form method="POST" action="{{ route('citizen.help.resolve', $ticket) }}">
                                    @csrf
                                    <button type="submit" class="{{ $btnGhost }}">Mark Resolved</button>
                                </form>
                            @endif

                            <a href="{{ $backRoute }}" class="{{ $btnGhost }}">Back</a>
                        </div>
                    </div>

                    {{-- Request details --}}
                    <div class="{{ $divider }} border-t p-(--sp)">
                        <div class="flex flex-col gap-0.5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:gap-x-(--gap)">
                            <p class="flex items-center gap-[0.6em] font-mono text-(length:--fs-xs) font-bold tracking-wide uppercase">
                                <svg class="size-[1.25em] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>
                                Initial request summary
                            </p>
                            <p class="{{ $muted }} font-mono text-(length:--fs-2xs)">
                                Submitted {{ $opened->format('M j, Y \a\t g:i A') }}
                            </p>
                        </div>

                        <dl class="mt-(--gap) grid grid-cols-2 gap-(--gap) text-(length:--fs-sm) sm:grid-cols-3">
                            <div class="min-w-0">
                                <dt class="{{ $label }}">Resident name</dt>
                                <dd class="wrap-anywhere mt-1 font-semibold">{{ $ticket->user?->name ?? auth()->user()->name }}</dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="{{ $label }}">Reason / category</dt>
                                <dd class="wrap-anywhere mt-1 font-semibold">{{ $category }}</dd>
                            </div>
                            <div class="col-span-2 min-w-0 sm:col-span-1">
                                <dt class="{{ $label }}">Reference ID</dt>
                                <dd class="wrap-anywhere mt-1 font-mono font-semibold">{{ $ticket->reference() }}</dd>
                            </div>
                        </dl>

                        @if (filled($details))
                            @php
                                // "Label: value" lines become side-by-side fields; anything else stays plain text
                                $detailLines = collect(preg_split('/\R/', $details))->map('trim')->filter()->values();
                            @endphp
                            <dl class="mt-(--gap) grid grid-cols-2 gap-(--gap) text-(length:--fs-sm) sm:grid-cols-[repeat(auto-fit,minmax(min(100%,14rem),1fr))]">
                                @foreach ($detailLines as $line)
                                    @if (str_contains($line, ':'))
                                        <div class="min-w-0">
                                            <dt class="{{ $label }}">{{ trim(\Illuminate\Support\Str::before($line, ':')) }}</dt>
                                            <dd class="wrap-anywhere mt-1 font-semibold">{{ trim(\Illuminate\Support\Str::after($line, ':')) }}</dd>
                                        </div>
                                    @else
                                        <p class="wrap-anywhere col-span-full">{{ $line }}</p>
                                    @endif
                                @endforeach
                            </dl>
                        @endif
                    </div>
                </div>

                {{-- Auto-logged strip --}}
                <div class="{{ $divider }} text-(--gray-600) dark:text-(--gray-300) mt-[calc(var(--gap)*0.75)] flex flex-wrap items-center gap-x-[0.6em] gap-y-1 rounded-lg border px-[calc(var(--sp)*0.8)] py-[calc(var(--sp)*0.5)] text-(length:--fs-xs)">
                    <svg class="size-[1.3em] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    <p class="min-w-0 flex-1"><span class="font-semibold text-current">Request received</span> • Typical barangay staff response within 24 hours.</p>
                    <span class="ml-auto hidden font-mono text-(length:--fs-2xs) uppercase opacity-60 sm:inline">Auto-logged</span>
                </div>

                {{-- Messages --}}
                @if ($messages->hasPages())
                    <x-tables.pager :paginator="$messages" :per-page-options="[]" previous-label="Newer messages" next-label="Older messages" />
                @endif

                @forelse ($list as $i => $message)
                    @php
                        $mine = $message->user_id === auth()->id();
                        $prev = $list[$i - 1] ?? null;
                        $next = $list[$i + 1] ?? null;
                        $date = $at($message);
                        $newDay = !$prev || !$at($prev)->isSameDay($date);
                        $first = $prev && !$newDay && !$prev->is_system && $prev->user_id === $message->user_id;
                        $last = !(
                            $next &&
                            !$next->is_system &&
                            $next->user_id === $message->user_id &&
                            $at($next)->isSameDay($date)
                        );
                        $imageOnly = $message->attachment_path && $message->imageContentType() && blank($message->body);
                        $initials = collect(explode(' ', trim($message->user?->name ?? '')))
                            ->filter()->take(2)->map(fn($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
                    @endphp

                    @if ($newDay)
                        <div class="text-(--gray-400) mt-[calc(var(--gap)*1.5)] flex items-center gap-(--gap) font-mono text-(length:--fs-2xs) uppercase">
                            <span class="bg-(--gray-200) dark:bg-(--gray-700) h-px flex-1"></span>
                            {{ $dayLabel($date) }}
                            <span class="bg-(--gray-200) dark:bg-(--gray-700) h-px flex-1"></span>
                        </div>
                    @endif

                    @if ($message->is_system)
                        <p class="text-(--gray-400) mt-(--gap) text-center text-(length:--fs-xs)">{{ $message->body }}</p>
                    @else
                        <div @class([
                            'flex items-end gap-[calc(var(--gap)*0.6)]',
                            'flex-row-reverse' => $mine,
                            'mt-1' => $first,
                            'mt-(--gap)' => !$first,
                        ])>
                            @unless ($mine)
                                @if ($last)
                                    <span class="bg-(--blue-850) flex size-(--avatar) shrink-0 items-center justify-center rounded-full text-[calc(var(--avatar)*0.34)] font-bold text-white">{{ $initials ?: 'BC' }}</span>
                                @else
                                    <span class="w-(--avatar) shrink-0"></span>
                                @endif
                            @endunless

                            <div @class(['flex min-w-0 max-w-[88%] flex-col sm:max-w-[min(80%,44rem)]', 'items-end' => $mine, 'items-start' => !$mine])>
                                @unless ($first)
                                    <div class="{{ $muted }} mb-1 flex flex-wrap items-center gap-[0.6em] text-(length:--fs-xs)">
                                        @if ($mine)
                                            <span class="font-mono text-(length:--fs-2xs)">{{ $date->format('g:i A') }}</span>
                                            <span class="font-semibold">You</span>
                                        @else
                                            <x-tickets.message-sender :message="$message" :ticket="$ticket" />
                                            <span class="font-mono text-(length:--fs-2xs)">{{ $date->format('g:i A') }}</span>
                                        @endif
                                    </div>
                                @endunless

                                <div @class([
                                    'rounded-[0.9em] text-(length:--fs-base) leading-snug sm:leading-normal',
                                    'px-[0.9em] py-[0.55em]' => !$imageOnly,
                                    'bg-(--blue-600) text-(--white)' => $mine && !$imageOnly,
                                    'bg-(--white) text-(--gray-900) ring-1 ring-(--gray-200) dark:bg-(--gray-700) dark:text-(--gray-50) dark:ring-(--gray-600)' => !$mine && !$imageOnly,
                                    'rounded-br-sm' => $mine && $last,
                                    'rounded-bl-sm' => !$mine && $last,
                                ])>
                                    @if (filled($message->body))
                                        <p class="wrap-anywhere whitespace-pre-line">{{ $message->body }}</p>
                                    @endif
                                    <x-tickets.attachment :message="$message" />
                                </div>
                            </div>
                        </div>
                    @endif
                @empty
                    <div class="text-(--gray-400) mt-6 text-center text-(length:--fs-sm)">No messages yet.</div>
                @endforelse
            </div>

            {{-- Reply (only while the ticket is open) --}}
            @if ($isOpen)
                <div class="border-t border-(--gray-200) p-(--gap) dark:border-(--gray-700)">
                    <x-tickets.composer :action="$application ? route('citizen.tickets.reply', $application) : route('citizen.help.reply', $ticket)" />
                </div>
            @else
                <p
                    class="border-(--gray-200) bg-(--gray-50) text-(--gray-500) dark:border-(--gray-700) dark:bg-(--gray-900) border-t p-(--sp) text-center text-(length:--fs-sm)">
                    This ticket is closed. You can no longer send messages.
                </p>
            @endif
        </section>
    </div>

    <script>
        (() => {
            const getBox = () => document.getElementById('messages');
            const view = { stick: true, top: 0 }; // remembers where the reader was

            const remember = () => {
                const box = getBox();
                if (!box) return;
                view.top = box.scrollTop;
                view.stick = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
            };
            const restore = () => {
                const box = getBox();
                if (box) box.scrollTop = view.stick ? box.scrollHeight : view.top;
            };

            restore(); // start at the latest message
            document.addEventListener('scroll', (e) => { if (e.target?.id === 'messages') remember(); }, true);

            // The layout's live-sync replaces the whole page content: put the reader back where they were
            document.addEventListener('citizen:content-swapped', restore);

            // Every 5 seconds, fetch this page again and swap only the message list
            setInterval(async () => {
                if (document.hidden) return; // skip while the tab is in the background

                try {
                    const html = await (await fetch(location.href)).text();
                    const fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('messages');
                    const box = getBox();
                    if (!fresh || !box) return;

                    remember();
                    if (fresh.innerHTML !== box.innerHTML) {
                        box.innerHTML = fresh.innerHTML;
                        restore(); // follow new messages only if already at the bottom
                    }
                } catch (e) {
                    // network problem: try again on the next round
                }
            }, 5000);
        })();
    </script>
@endsection
@section('hide_footer', true)