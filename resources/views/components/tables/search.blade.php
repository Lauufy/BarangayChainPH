{{--
    Live search filters rows in the same section by default.
    Pass a name to submit the field as part of a server-side search form.

    <x-tables.search placeholder="Search by name" />
--}}
@props([
    'placeholder' => 'Start searching...',
    'compact' => false,
    'name' => null,
    'value' => '',
    'label' => null,
    'maxLength' => null,
])

<div {{ $attributes->class(['w-full min-w-0', 'sm:w-44 lg:w-60' => $compact, 'sm:w-72' => !$compact]) }}>
    <div class="relative">
        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        </span>
        <input type="{{ $name ? 'search' : 'text' }}" autocomplete="off" placeholder="{{ $placeholder }}"
            @if ($name)
                name="{{ $name }}" value="{{ $value }}" enterkeyhint="search"
                @if ($maxLength) maxlength="{{ $maxLength }}" @endif
                @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
            @else
                data-table-search
            @endif
            aria-label="{{ $label ?? ($compact ? 'Search this page of the table' : 'Search this table') }}"
            @class([
                'w-full pl-10 text-sm',
                'pr-3 aria-invalid:border-rose-600!' => $name,
                'pr-10' => !$name,
                'table-query-field placeholder-shown:pr-3' => $compact,
                'h-10 rounded-lg border border-slate-200 bg-white text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-(--blue-850) dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:ring-(--blue-600)' => !$compact,
            ])>
        @unless ($name)
            <button type="button" data-table-search-clear aria-label="Clear search" style="display: none"
                class="absolute right-2.5 top-1/2 grid size-6 -translate-y-1/2 place-items-center rounded text-slate-400 hover:text-slate-700 dark:hover:text-slate-200">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
            </button>
        @endunless
    </div>
</div>
