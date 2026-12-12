<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <title>@yield('title') | {{ $barangayName }}</title>
    <link rel="icon" type="image/png" href="{{ asset('img/branding/barangaychain-lg1.png') }}">
    @vite(['resources/css/app.css'])
    @stack('head')
</head>

@php
    // Content column: widens with the screen, and side padding respects phone notches.
    $container = 'mx-auto w-full max-w-2xl px-3 sm:px-6 md:max-w-3xl lg:max-w-4xl lg:px-8 xl:max-w-5xl '
        . 'pl-[max(0.75rem,env(safe-area-inset-left))] pr-[max(0.75rem,env(safe-area-inset-right))] '
        . 'sm:pl-[max(1.5rem,env(safe-area-inset-left))] sm:pr-[max(1.5rem,env(safe-area-inset-right))] '
        . 'lg:pl-[max(2rem,env(safe-area-inset-left))] lg:pr-[max(2rem,env(safe-area-inset-right))]';

    // Header and footer share this wider shell (same as the footer's own width).
    $shell = 'mx-auto w-full max-w-7xl '
        . 'pl-[max(1rem,env(safe-area-inset-left))] pr-[max(1rem,env(safe-area-inset-right))] '
        . 'sm:pl-[max(2rem,env(safe-area-inset-left))] sm:pr-[max(2rem,env(safe-area-inset-right))]';
;
@endphp

<body class="flex min-h-screen flex-col bg-slate-50 font-sans text-base text-slate-900 antialiased selection:bg-blue-100 selection:text-blue-950 dark:bg-slate-950 dark:text-slate-100 dark:selection:bg-blue-900 dark:selection:text-blue-50">

    <a href="#main"
        class="sr-only z-50 rounded-md bg-blue-700 px-4 py-2 text-sm font-medium text-white focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-400">
        Skip to content
    </a>

    {{-- Header --}}
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 py-2 backdrop-blur supports-backdrop-filter:bg-white/75 dark:border-slate-800 dark:bg-slate-950/90 dark:supports-backdrop-filter:bg-slate-950/75">
        <div class="{{ $shell }} flex h-14 items-center justify-between gap-3 sm:h-13">
            <a href="{{ url('/') }}" aria-label="BarangayChain PH home"
                class="shrink-0 rounded-md focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600 dark:focus-visible:outline-blue-400">
                <img src="{{ asset('img/branding/brgychainlogo.png') }}" alt="BarangayChain PH"
                    class="h-9 w-auto max-w-none object-contain sm:h-10">
            </a>

            <a href="{{ route('home') }}"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium text-blue-700 transition-colors hover:bg-blue-50 focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-blue-600 sm:px-4 sm:py-2 dark:text-blue-300 dark:hover:bg-blue-950 dark:focus-visible:outline-blue-400">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 4 6 10l6 6" />
                </svg>
                Back
            </a>
        </div>
    </header>

    {{-- Content --}}
    <main id="main" class="{{ $container }} flex-1 pb-10 pt-6 sm:pb-14 sm:pt-10 lg:pb-16 lg:pt-12">
        @yield('content')
    </main>

    {{-- Footer --}}
    <x-partials.section-footer :container="$shell" />

    @stack('scripts')
</body>

</html>