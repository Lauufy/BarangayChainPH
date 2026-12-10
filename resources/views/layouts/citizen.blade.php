<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-pt-[calc(var(--header-h)+0.5rem)] scroll-smooth motion-reduce:scroll-auto">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#173266" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#070b24" media="(prefers-color-scheme: dark)">
    <title>@yield('title', 'Citizen Portal') | Barangay San Luis</title>
    <link rel="icon" type="image/png" href="{{ asset('img/branding/barangaychain-lg1.png') }}">

    {{-- Apply the saved theme before first paint --}}
    <script>
        try {
            const t = localStorage.getItem('theme');
            document.documentElement.classList.toggle('dark', t ? t === 'dark' : matchMedia('(prefers-color-scheme: dark)')
                .matches);
        } catch (e) {}
    </script>

    {{-- Fluid scale shared by every citizen page: text, spacing and controls grow smoothly with the screen --}}
    <style>
        :root {
            --header-h: 4.5rem; /* real value is measured by the script at the bottom of the page */
            --gutter: clamp(0.75rem, 0.4rem + 1.6vw, 2rem);
            --page-py: clamp(1.5rem, 1rem + 2vw, 3rem);
            --gap: clamp(0.5rem, 0.38rem + 0.6vw, 1rem);
            --btn: clamp(2.25rem, 2rem + 0.8vw, 2.75rem);
            --fs-xs: clamp(0.6875rem, 0.64rem + 0.25vw, 0.8125rem);
            --fs-sm: clamp(0.8125rem, 0.76rem + 0.3vw, 0.9375rem);
            --fs-base: clamp(0.9375rem, 0.88rem + 0.3vw, 1.0625rem);
            --fs-lg: clamp(1.0625rem, 0.95rem + 0.5vw, 1.25rem);
            --fs-display: clamp(1.75rem, 1.2rem + 2.5vw, 2.75rem);
        }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body
    class="text-(--blue-700) dark:bg-(--blue-850) bg-(--off-white) dark:text-(--off-white) flex min-h-dvh flex-col overflow-x-clip font-sans antialiased transition-colors duration-300">

    <a href="#citizen-page-content"
        class="text-(--blue-700) focus:z-60 sr-only rounded-sm bg-white px-4 py-2 text-sm font-semibold focus:not-sr-only focus:fixed focus:left-4 focus:top-4">
        Skip to main content
    </a>

    {{-- Header --}}
    <header
        class="border-(--blue-700)/10 text-(--blue-700) dark:bg-(--blue-850)/96 bg-white/96 dark:text-(--off-white) sticky top-0 z-50 border-b backdrop-blur-md dark:border-white/10">

        {{-- Mobile back header: shown only when a page sets @section('back_url') --}}
        @hasSection('back_url')
            <div class="mx-auto flex max-w-7xl items-center justify-between gap-1 px-(--gutter) py-3 lg:hidden">
                <a href="@yield('back_url')" aria-label="Go back"
                    class="hover:bg-(--blue-700)/10 focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) flex min-h-11 min-w-0 items-center gap-1 rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 dark:hover:bg-white/10">
                    <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5"
                        viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                    <span class="Inter text-(length:--fs-sm) font-semibold capitalize tracking-tight">@yield('back_title')</span>
                </a>
                <x-partials.logo />
            </div>
        @endif

        {{-- Default header (always on desktop; on mobile unless the back header is used) --}}
        <div
            class="@hasSection('back_url') max-lg:hidden @endif mx-auto flex max-w-7xl items-center justify-between gap-[clamp(0.75rem,0.4rem+1.5vw,1.5rem)] px-(--gutter) py-3.5">
            <x-partials.logo />

            {{-- Desktop navigation --}}
            <nav aria-label="Main navigation" class="hidden items-center gap-6 lg:flex">
                <x-navigation.citizen-nav-links />
            </nav>

            <div class="flex shrink-0 items-center gap-1 sm:gap-3">
                <div class="hidden lg:block"><x-partials.theme-toggle /></div>

                {{-- Notification bell (hidden for guests and on print/preview pages) --}}
                @auth
                    @unless (request()->routeIs(
                            'permits.verify',
                            'citizen.applications.show',
                            'citizen.applications.print',
                            'citizen.certificate-of-indigency.preview',
                            'citizen.barangay-clearance.preview',
                            'citizen.certificate-of-residency.preview'))
                        @php($unreadNotificationCount = auth()->user()->unreadNotifications()->count())
                        <details id="notification-menu" class="sm:relative">
                            <summary aria-label="Open notifications"
                                class="hover:bg-(--blue-700)/10 focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) relative flex size-11 cursor-pointer list-none items-center justify-center rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 dark:hover:bg-white/10 [&::-webkit-details-marker]:hidden">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"
                                    aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                                </svg>
                                @if ($unreadNotificationCount > 0)
                                    <span id="notification-count"
                                        class="bg-(--red-600) text-(--white) absolute right-0.5 top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full px-1 text-[11px] font-bold leading-none">{{ $unreadNotificationCount > 9 ? '9+' : $unreadNotificationCount }}</span>
                                @endif
                            </summary>

                            <div
                                class="border-(--blue-700)/10 bg-(--white) dark:bg-(--blue-850) absolute inset-x-4 top-full z-40 mt-2 overflow-hidden rounded-xl border p-3 shadow-xl sm:inset-x-auto sm:right-0 sm:w-[min(26rem,calc(100vw-2rem))] dark:border-white/15">

                                {{-- Header --}}
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-(--blue-700) dark:text-(--off-white) text-(length:--fs-lg) font-bold leading-tight">
                                            Notifications</p>
                                        <p id="notification-subtitle"
                                            class="text-(--blue-700)/70 dark:text-(--off-white)/70 mt-0.5 text-(length:--fs-xs)">
                                            @if ($unreadNotificationCount > 0)
                                                You have {{ $unreadNotificationCount }} new
                                                {{ str('notification')->plural($unreadNotificationCount) }}.
                                            @else
                                                You're all caught up.
                                            @endif
                                        </p>
                                    </div>

                                    @if ($unreadNotificationCount > 0)
                                        <form id="mark-all-form" method="POST"
                                            action="{{ route('citizen.notifications.read-all') }}">
                                            @csrf
                                            <button type="submit"
                                                class="focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) text-(--blue-700)/80 dark:text-(--off-white)/80 border-(--blue-700)/15 hover:bg-(--blue-700)/5 flex shrink-0 items-center gap-1.5 rounded-lg border bg-white px-3 py-1.5 text-(length:--fs-xs) font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 dark:border-white/15 dark:bg-white/5 dark:hover:bg-white/10">
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none"
                                                    stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                                    stroke-linejoin="round" aria-hidden="true">
                                                    <path d="M20 6 9 17l-5-5" />
                                                </svg>
                                                Mark all as read
                                            </button>
                                        </form>
                                    @endif
                                </div>

                                {{-- Tabs --}}
                                <div
                                    class="border-(--blue-700)/10 dark:border-(--celadon-500)/10 mt-3 grid grid-cols-2 overflow-hidden rounded-lg border bg-white p-1 dark:bg-white/5">
                                    <button type="button" data-notif-tab="all" aria-pressed="true"
                                        class="bg-(--blue-700) text-(--off-white) dark:bg-(--celadon-500) dark:text-(--blue-850) focus-visible:outline-(--blue-700) rounded-sm py-1.5 text-(length:--fs-xs) font-bold uppercase tracking-wide transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2">
                                        All
                                    </button>
                                    <button type="button" data-notif-tab="unread" aria-pressed="false"
                                        class="text-(--blue-700) dark:text-(--off-white) focus-visible:outline-(--blue-700) rounded-sm py-1.5 text-(length:--fs-xs) font-bold uppercase tracking-wide transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2">
                                        Unread
                                    </button>
                                </div>

                                {{-- List --}}
                                <div class="mt-2.5 max-h-[min(20rem,calc(100dvh-16rem))] space-y-1 overflow-y-auto">
                                    @forelse (auth()->user()->notifications()->latest()->limit(10)->get() as $n)
                                        <form method="POST" action="{{ route('citizen.notifications.read', $n->id) }}"
                                            data-notification-item data-unread="{{ $n->read_at === null ? '1' : '0' }}"
                                            class="border-(--blue-700)/10 relative flex items-start gap-2 rounded-lg border bg-white p-2.5 dark:border-white/10 dark:bg-white/5">
                                            @csrf
                                            <input type="hidden" name="open" value="1">

                                            @switch($n->data['status'] ?? 'info')
                                                @case('verified')
                                                    <span
                                                        class="text-(--green-600) dark:text-(--green-300) relative flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_srgb,var(--green-500)_18%,transparent)]">
                                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.6"
                                                            viewBox="0 0 24 24" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                                        </svg>
                                                    </span>
                                                @break

                                                @case('rejected')
                                                    <span
                                                        class="text-(--red-600) dark:text-(--red-500) relative flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_srgb,var(--red-500)_15%,transparent)]">
                                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.6"
                                                            viewBox="0 0 24 24" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                                        </svg>
                                                    </span>
                                                @break

                                                @default
                                                    <span
                                                        class="text-(--amber-500) relative flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_srgb,var(--amber-500)_18%,transparent)]">
                                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.6"
                                                            viewBox="0 0 24 24" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                                                        </svg>
                                                    </span>
                                            @endswitch

                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-start justify-between gap-1">
                                                    <div class="flex min-w-0 items-center gap-1">
                                                        <button type="submit"
                                                            class="text-(--blue-700) dark:text-(--off-white) cursor-pointer text-left text-(length:--fs-sm) font-bold after:absolute after:inset-0 hover:underline">
                                                            {{ $n->data['title'] ?? 'Notification' }}
                                                            @if ($n->read_at === null)
                                                                <span data-unread-dot
                                                                    class="bg-(--blue-700) dark:bg-(--celadon-500) ml-1 inline-block h-2 w-2 rounded-full align-middle">
                                                                    <span class="sr-only">Unread</span>
                                                                </span>
                                                            @endif
                                                        </button>
                                                    </div>
                                                    <span
                                                        class="text-(--blue-700)/70 dark:text-(--off-white)/70 shrink-0 whitespace-nowrap text-(length:--fs-xs)">{{ $n->created_at->diffForHumans() }}</span>
                                                </div>
                                                <span
                                                    class="text-(--blue-700)/70 dark:text-(--off-white)/70 mt-0.5 block text-(length:--fs-xs) leading-snug">{{ $n->data['message'] ?? '' }}</span>
                                            </div>
                                        </form>
                                    @empty
                                        <p
                                            class="text-(--blue-700)/70 dark:text-(--off-white)/70 px-2 py-8 text-center text-(length:--fs-sm)">
                                            No notifications yet.</p>
                                    @endforelse

                                    <p data-notif-unread-empty hidden
                                        class="text-(--blue-700)/70 dark:text-(--off-white)/70 px-2 py-8 text-center text-(length:--fs-sm)">
                                        No unread notifications.</p>
                                </div>

                                {{-- Footer --}}
                                <div class="mt-3 text-center">
                                    <a href="{{ route('citizen.notifications') }}"
                                        class="focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) text-(--blue-700) dark:text-(--celadon-500) rounded-sm text-(length:--fs-sm) font-bold underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2">View
                                        all</a>
                                </div>
                            </div>
                        </details>
                    @endunless
                @endauth

                {{-- User menu (logged-in users) or login link (guests) --}}
                @auth
                    <details id="user-menu" class="group relative shrink-0">
                        <summary aria-label="Open user menu"
                            class="hover:bg-(--blue-700)/10 focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) flex cursor-pointer list-none items-center gap-3 rounded-sm p-1.5 focus-visible:outline-2 focus-visible:outline-offset-2 dark:hover:bg-white/10 [&::-webkit-details-marker]:hidden">
                            <span class="hidden text-right lg:block">
                                <span
                                    class="text-(--blue-700) dark:text-(--off-white) block max-w-40 truncate text-(length:--fs-sm) font-bold">{{ auth()->user()->name }}</span>
                                <span class="text-(--blue-700)/70 dark:text-(--off-white)/70 block text-(length:--fs-xs)">{{ ucfirst(auth()->user()->role) }}</span>
                            </span>

                            @if (auth()->user()->citizenProfile?->photo_path)
                                <img src="{{ route('citizen.profile.photo.show') }}" alt=""
                                    class="hidden h-10 w-10 rounded-full object-cover lg:block">
                            @else
                                <span
                                    class="bg-(--blue-700) text-(--off-white) dark:bg-(--celadon-500) dark:text-(--blue-850) hidden h-10 w-10 items-center justify-center rounded-full font-bold lg:flex">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                            @endif

                            {{-- Mobile menu icon --}}
                            <span class="grid size-8 place-items-center lg:hidden">
                                <svg class="h-6 w-6 group-open:hidden" fill="none" stroke="currentColor"
                                    stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
                                </svg>
                                <svg class="hidden h-6 w-6 group-open:block" fill="none" stroke="currentColor"
                                    stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
                                </svg>
                            </span>
                        </summary>

                        <div
                            class="border-(--blue-700)/10 dark:bg-(--blue-850)/97 absolute right-0 z-40 mt-2 max-h-[calc(100dvh-var(--header-h)-1rem)] w-72 max-w-[calc(100vw-2rem)] overflow-y-auto rounded-xl border bg-white p-2 shadow-xl dark:border-white/15">
                            <div class="border-(--blue-700)/10 mb-2 border-b px-3 pb-3 pt-2 dark:border-white/10">
                                <p class="text-(--blue-700) dark:text-(--off-white) truncate font-bold">
                                    {{ auth()->user()->name }}</p>
                                <p class="text-(--blue-700)/70 dark:text-(--off-white)/70 truncate text-(length:--fs-xs)">
                                    {{ auth()->user()->email }}</p>
                            </div>

                            {{-- Mobile navigation --}}
                            <nav aria-label="Mobile navigation"
                                class="border-(--blue-700)/10 mb-2 flex flex-col gap-1 border-b pb-2 lg:hidden dark:border-white/10">
                                <x-navigation.citizen-nav-links :mobile="true" />
                            </nav>

                            {{-- Theme toggle (phone only; on desktop it sits in the header) --}}
                            <div class="flex items-center justify-between gap-2 px-3 py-1 text-(length:--fs-sm) lg:hidden">
                                <span>Theme</span>
                                <x-partials.theme-toggle />
                            </div>

                            <a href="{{ route('citizen.profile') }}"
                                class="hover:bg-(--blue-700)/10 focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) block rounded-sm px-3 py-2.5 text-(length:--fs-sm) focus-visible:outline-2 focus-visible:outline-offset-2 dark:hover:bg-white/10">Account & Security</a>

                            <a href="{{ route('citizen.identity-verification') }}"
                                class="hover:bg-(--blue-700)/10 focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) flex items-center justify-between gap-2 rounded-sm px-3 py-2.5 text-(length:--fs-sm) focus-visible:outline-2 focus-visible:outline-offset-2 dark:hover:bg-white/10">
                                <span>Identity verification</span>

                                @if (auth()->user()->isIdentityVerified())
                                    <span id="identity-status-badge"
                                        data-identity-status="{{ auth()->user()->identityStatus() }}"
                                        class="text-(--green-700) dark:text-(--green-300) rounded-full bg-[color-mix(in_srgb,var(--green-500)_18%,transparent)] px-2 py-0.5 text-(length:--fs-xs) font-bold">Verified</span>
                                @elseif (auth()->user()->identityStatus() === 'pending')
                                    <span id="identity-status-badge"
                                        data-identity-status="{{ auth()->user()->identityStatus() }}"
                                        class="text-(--amber-500) rounded-full bg-[color-mix(in_srgb,var(--amber-500)_20%,transparent)] px-2 py-0.5 text-(length:--fs-xs) font-bold">Pending</span>
                                @else
                                    <span id="identity-status-badge"
                                        data-identity-status="{{ auth()->user()->identityStatus() }}"
                                        class="text-(--red-600) dark:text-(--red-500) rounded-full bg-[color-mix(in_srgb,var(--red-500)_15%,transparent)] px-2 py-0.5 text-(length:--fs-xs) font-bold">Required</span>
                                @endif
                            </a>

                            <a href="{{ route('citizen.help.index') }}"
                                class="hover:bg-(--blue-700)/10 focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) block rounded-sm px-3 py-2.5 text-(length:--fs-sm) focus-visible:outline-2 focus-visible:outline-offset-2 dark:hover:bg-white/10">Help</a>

                            <form method="POST" action="{{ route('logout') }}"
                                class="border-(--blue-700)/10 mt-2 border-t pt-2 dark:border-white/10">
                                @csrf
                                <button
                                    class="text-(--red-600) dark:text-(--red-500) focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) w-full rounded-sm px-3 py-2.5 text-left text-(length:--fs-sm) font-semibold hover:bg-[color-mix(in_srgb,var(--red-500)_12%,transparent)] focus-visible:outline-2 focus-visible:outline-offset-2">Sign
                                    out</button>
                            </form>
                        </div>
                    </details>
                @else
                    <a href="{{ route('login') }}"
                        class="focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--celadon-500) rounded-sm px-2 py-1.5 text-(length:--fs-sm) font-semibold hover:underline focus-visible:outline-2 focus-visible:outline-offset-2">Sign
                        in</a>
                @endauth
            </div>
        </div>
    </header>

    @hasSection('flush')
        <main id="citizen-page-content" class="w-full flex-1">
        @else
            <main id="citizen-page-content"
                class="mx-auto w-full max-w-7xl flex-1 px-(--gutter) py-(--page-py)">
    @endif
    <x-feedbacks.toast />

    @yield('content')
    </main>

    @hasSection('footer')
        @yield('footer')
    @elseif (!View::hasSection('hide_footer'))
        @include('components.partials.section-footer')
    @endif

    {{-- Reload when the browser restores this page from the back/forward cache --}}
    <script>
        window.addEventListener('pageshow', function(event) {
            if (event.persisted) {
                window.location.reload();
            }
        });
    </script>

    {{-- Shared live-sync poller --}}
    @include('components.partials.live-sync')

    <script>
        const $ = (id) => document.getElementById(id);
        const bell = $('notification-menu');
        const menus = [$('user-menu'), bell].filter(Boolean);

        // ---------- Keep --header-h equal to the sticky header's real height ----------
        // Pages size themselves to "the screen minus the header" with it.
        const siteHeader = document.querySelector('body > header');
        if (siteHeader && 'ResizeObserver' in window) {
            new ResizeObserver(([entry]) => {
                document.documentElement.style.setProperty('--header-h', entry.target.getBoundingClientRect().height + 'px');
            }).observe(siteHeader);
        }

        // ---------- Notification tabs (state lives in the DOM, so it survives live-refresh swaps) ----------
        function currentNotifTab() {
            return bell?.querySelector('[data-notif-tab][aria-pressed="true"]')?.dataset.notifTab ?? 'all';
        }

        function applyNotifTab(filter) {
            if (!bell) return;

            const items = bell.querySelectorAll('[data-notification-item]');
            const emptyMsg = bell.querySelector('[data-notif-unread-empty]');
            let visible = 0;

            items.forEach((item) => {
                const show = filter === 'all' || item.dataset.unread === '1';
                item.style.display = show ? '' : 'none';
                if (show) visible++;
            });

            if (emptyMsg) emptyMsg.hidden = !(filter === 'unread' && visible === 0 && items.length > 0);

            bell.querySelectorAll('[data-notif-tab]').forEach((tab) => {
                const on = tab.dataset.notifTab === filter;
                tab.setAttribute('aria-pressed', String(on));
                tab.classList.toggle('bg-(--blue-700)', on);
                tab.classList.toggle('text-(--off-white)', on);
                tab.classList.toggle('dark:bg-(--celadon-500)', on);
                tab.classList.toggle('dark:text-(--blue-850)', on);
                tab.classList.toggle('text-(--blue-700)', !on);
                tab.classList.toggle('dark:text-(--off-white)', !on);
            });
        }

        bell?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-notif-tab]');
            if (tab) applyNotifTab(tab.dataset.notifTab);
        });

        // ---------- Live refresh: only when the server reports a change ----------
        function swap(fresh, current) {
            if (!fresh || !current) return;
            // Do not replace the bell panel while the user is reading it
            if (current.tagName === 'DETAILS' && current.open) return;
            if (current.id === 'citizen-page-content' &&
                current.querySelector('dialog[open], [role="dialog"]:not(.hidden), [data-modal]:not(.hidden)')) return;

            if (fresh.innerHTML !== current.innerHTML) {
                current.innerHTML = fresh.innerHTML;

                if (current.id === 'citizen-page-content') {
                    document.dispatchEvent(new CustomEvent('citizen:content-swapped'));
                }
            }
        }

        function hasUnsavedInput() {
            return [...document.querySelectorAll('form input, form textarea, form select')]
                .some((f) => f.type === 'file' ? f.files.length : f.value !== f.defaultValue);
        }

        @auth
        async function refreshContent() {
            const res = await fetch(location.href, {
                cache: 'no-store',
                headers: {
                    Accept: 'text/html'
                },
                credentials: 'same-origin'
            });

            // Session ended (e.g. signed out in another tab): go to the login page
            if (res.redirected) {
                location.reload();
                return;
            }
            if (!res.ok) throw new Error('Unable to synchronize the citizen page.');

            const fresh = new DOMParser().parseFromString(await res.text(), 'text/html');

            ['citizen-page-content', 'notification-menu'].forEach((id) => swap(fresh.getElementById(id), $(id)));

            const next = fresh.getElementById('identity-status-badge'),
                badge = $('identity-status-badge');
            if (next && badge) {
                badge.className = next.className;
                badge.dataset.identityStatus = next.dataset.identityStatus;
                badge.textContent = next.textContent;
            }
        }

        startLiveSync({
            url: "{{ route('sync.version', ['scope' => 'citizen']) }}",
            version: @json(\App\Support\SyncVersion::current(auth()->id(), 'citizen')),
            refresh: refreshContent,
            hasUnsavedInput,
        });
        @endauth

        // ---------- Outside click closes menus; opening one closes the other ----------
        document.addEventListener('click', (e) => menus.forEach((m) => m.contains(e.target) || m.removeAttribute('open')));
        menus.forEach((m) => m.addEventListener('toggle', () => m.open && menus.forEach((o) => o !== m && o.removeAttribute(
            'open'))));

        // ---------- Escape closes menus ----------
        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            menus.filter((m) => m.open).forEach((m) => {
                m.removeAttribute('open');
                m.querySelector('summary').focus();
            });
        });
    </script>
</body>

</html>
