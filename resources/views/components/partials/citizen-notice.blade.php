@props([
    'type' => 'blue',
    'title',
    'buttonText' => 'Submit a help request',
    'url' => null,
])

@php
    $colors = [
        'blue' => 'border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-800 dark:bg-blue-950/50 dark:text-blue-100',
        'amber' => 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100',
        'red' => 'border-red-200 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/50 dark:text-red-100',
        'green' => 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-100',
    ];

    $buttons = [
        'blue' => 'bg-blue-600 hover:bg-blue-700 text-white',
        'amber' => 'bg-amber-600 hover:bg-amber-700 text-white',
        'red' => 'bg-red-600 hover:bg-red-700 text-white',
        'green' => 'bg-emerald-600 hover:bg-emerald-700 text-white',
    ];
@endphp

<section {{ $attributes->class(['rounded-md border px-3 py-3 text-center mt-3 sm:px-5 sm:py-4 lg:py-5', $colors[$type] ?? $colors['blue']]) }}>
    <h2 class="text-sm font-bold leading-tight sm:text-base lg:text-lg">{{ $title }}</h2>

    <p class="mx-auto mt-0.5 max-w-xl text-xs leading-4 sm:text-sm sm:leading-5">
        {{ $slot }}
    </p>

    @if ($url)
        <div class="mt-2.5 flex justify-center sm:mt-3">
            <a href="{{ $url }}"
               class="inline-flex w-full items-center justify-center gap-1.5 rounded-full px-4 py-1.5 text-xs font-semibold transition sm:w-auto sm:px-5 sm:py-2 sm:text-sm {{ $buttons[$type] ?? $buttons['blue'] }}">
                {{ $buttonText }}
            </a>
        </div>
    @endif
</section>