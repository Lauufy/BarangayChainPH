<div class="mb-2 sm:mb-10 mt-3 flex items-center justify-between gap-4">
    <a href="{{ url()->previous(url('/')) }}"
        onclick="if (history.length > 1 && document.referrer.startsWith(location.origin)) { event.preventDefault(); history.back(); }"
        class="group inline-flex shrink-0 items-center gap-2 rounded-sm text-sm font-medium text-slate-700 transition-colors hover:text-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-900 focus-visible:ring-offset-4 dark:text-slate-200 dark:hover:text-white dark:focus-visible:ring-white">
        <svg class="size-4 transition-transform duration-150 group-hover:-translate-x-0.5" fill="none"
            viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
        </svg>
        <span class="font-sans text-base font-bold uppercase tracking-[0.02em] group-hover:underline group-hover:underline-offset-4">Back</span>
    </a>

    {{-- Logo: phone/tablet only, turns white in dark mode --}}
    <img src="{{ asset('img/branding/brgychainlogo.png') }}" alt="BarangayChain Logo"
        class="h-8 w-auto lg:hidden dark:brightness-0 dark:invert">
</div>