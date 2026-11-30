@php
    $ring = 'focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-(--blue-700) dark:focus-visible:outline-(--blue-300)';
    $link = 'rounded-sm py-0.5 text-(--gray-600) transition-colors hover:text-(--blue-700) dark:text-(--gray-400) dark:hover:text-(--blue-300) ' . $ring;

    $links = [
        [route('privacy'), 'Privacy Notice', false],
        [route('terms'), 'Terms of Service', false],
        ['mailto:barangaychain@gmail.com', 'barangaychain@gmail.com', false],
        ['https://www.facebook.com/barangay.sanluis.35', 'Facebook', true],
    ];
@endphp

<footer class="mt-auto border-t border-(--gray-200) dark:border-(--gray-700)">
    <div class="mx-auto flex max-w-7xl flex-col items-center gap-2.5 px-4 py-3.5 text-center sm:px-8 md:flex-row md:justify-between md:gap-4 md:py-5 md:text-left">

        {{-- Important links (top on phone, right on desktop) --}}
        <nav aria-label="Footer"
            class="order-1 flex flex-wrap items-center justify-center gap-x-3.5 gap-y-1 text-[11px] leading-tight sm:gap-x-5 md:order-2 md:text-xs">
            @foreach ($links as [$href, $text, $external])
                <a href="{{ $href }}" class="{{ $link }}"
                    @if ($external) target="_blank" rel="noopener noreferrer" @endif>{{ $text }}</a>
            @endforeach
        </nav>

        {{-- Logo and copyright (bottom on phone, left on desktop) --}}
        <a href="{{ route('citizen.dashboard') }}"
            class="order-2 flex w-full items-center justify-center gap-2 rounded-sm border-t border-(--gray-200) pt-2.5 dark:border-(--gray-700) md:order-1 md:w-auto md:justify-start md:gap-3 md:border-0 md:pt-0 {{ $ring }}">
            <img src="{{ asset('img/branding/barangaychain-lg1.png') }}" alt="BarangayChain PH" loading="lazy"
                class="h-5 w-5 shrink-0 object-contain md:h-8 md:w-8">
            <span class="min-w-0 text-left text-[10px] leading-snug text-(--gray-500) dark:text-(--gray-400) md:text-xs">
                &copy; {{ now()->year }} Barangay San Luis, Antipolo City. All rights reserved.
            </span>
        </a>

    </div>
</footer>