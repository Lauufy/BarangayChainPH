@props([
    'url',
    'trigger' => 'load',
    'skeleton' => 'block',
    'height' => 'h-72',
    'rows' => 5,
    'cols' => 4,
    'scope' => null,
    'filterForm' => null,
    'fallbackUrl' => null,
    'statCount' => 4,
    'statGrid' => 'grid-cols-1 min-[420px]:grid-cols-2 lg:grid-cols-4',
])

@php
    $url = (string) $url;
@endphp

<div
    {{ $attributes->merge(['class' => 'min-w-0']) }}
    data-lazy-section
    data-lazy-url="{{ $url }}"
    data-lazy-trigger="{{ $trigger }}"
    @if ($scope) data-lazy-scope="{{ $scope }}" @endif
    @if ($filterForm) data-lazy-filter-form="{{ $filterForm }}" @endif
    aria-busy="true"
>
    <span class="sr-only" data-lazy-status aria-live="polite">Loading…</span>
    <div data-lazy-skeleton>
        @switch($skeleton)
            @case('stat')
                <div class="grid {{ $statGrid }} overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                    @for ($card = 0; $card < $statCount; $card++)
                        <x-skeleton.stat />
                    @endfor
                </div>
                @break
            @case('table')
                <x-skeleton.table :rows="$rows" :cols="$cols" />
                @break
            @case('text')
                <x-skeleton.text :lines="$rows" />
                @break
            @default
                <x-skeleton.block :height="$height" />
        @endswitch
        @if ($trigger === 'click')
            <button type="button" data-lazy-load
                class="mt-3 inline-flex rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                Load section
            </button>
        @endif
    </div>

    <noscript>
        <a href="{{ $fallbackUrl ?? $url }}" class="inline-flex rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-200">
            Load section
        </a>
    </noscript>
</div>
