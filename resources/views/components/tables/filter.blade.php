{{--
    Reusable dropdown filter. Picking an option reloads the page with ?param=value.

    <x-tables.filter param="users_status" title="Account status" all-label="All statuses"
        :options="$statuses" :selected="$status" :reset="['users_page']" />
--}}
@props([
    'param',
    'options' => [],
    'selected' => null,
    'label' => 'Filter',
    'title' => null,
    'allLabel' => 'All',
    'reset' => [],
    'type' => 'menu',
    'clearUrl' => null,
    'queryAction' => null,
    'queryParams' => [],
])

@if ($type === 'date')
    <div {{ $attributes->class('flex w-full min-w-0 items-center gap-1 sm:w-36 lg:w-40') }}>
        <input type="date" name="{{ $param }}" value="{{ $selected }}" min="0001-01-02" max="9999-12-31"
            aria-label="{{ $title ?? $label }}" title="{{ $title ?? $label }}" data-table-query-date
            class="table-query-field w-full min-w-0 px-2 text-xs sm:text-sm">
        @if ($clearUrl)
            <a href="{{ $clearUrl }}" aria-label="Clear date filter" title="Clear date filter"
                class="grid size-7 shrink-0 place-items-center rounded-md text-(--blue-600) hover:bg-(--blue-50) focus-visible:outline-2 focus-visible:outline-(--blue-500) dark:text-(--blue-200) dark:hover:bg-(--blue-800)">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </a>
        @endif
    </div>
@elseif ($type === 'select')
    <select name="{{ $param }}" aria-label="{{ $title ?? $label }}" data-table-query-select
        {{ $attributes->class('table-query-field min-w-0 w-full px-3 text-sm sm:w-auto') }}>
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
@else
@php
    $selected = (string) $selected;
    $choices = ['' => $allLabel] + $options;
    $resetQuery = array_fill_keys(array_merge(['page', 'search'], $reset), null);
@endphp

<details {{ $attributes->class('relative') }}>
    <summary class="flex h-10 cursor-pointer list-none items-center gap-2 rounded-lg border border-(--gray-200) px-3 text-sm font-medium text-(--blue-800) hover:bg-(--gray-50) dark:border-(--gray-700) dark:text-(--blue-100) dark:hover:bg-(--blue-800) [&::-webkit-details-marker]:hidden">
        <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M3 5h18M6 12h12m-9 7h6" /></svg>
        {{ $selected !== '' ? ($options[$selected] ?? $label) : $label }}
    </summary>
    <div class="absolute right-0 z-20 mt-1 w-44 rounded-xl border border-(--gray-200) bg-(--white) p-1.5 shadow-md dark:border-(--gray-700) dark:bg-(--blue-900)">
        @if ($title)
            <p class="px-2 py-1.5 text-xs font-semibold uppercase text-(--gray-500) dark:text-(--gray-400)">{{ $title }}</p>
        @endif

        @foreach ($choices as $value => $text)
            @php
                $isActive = $selected === (string) $value;
                $url = $queryAction
                    ? url()->query($queryAction, ($value === '' ? [] : [$param => $value]) + \Illuminate\Support\Arr::except($queryParams, [$param, 'page', ...$reset]))
                    : request()->fullUrlWithQuery(array_merge($resetQuery, [$param => $value === '' ? null : $value]));
            @endphp
            <a href="{{ $url }}"
                @if ($isActive) aria-current="true" @endif
                class="flex items-center justify-between rounded-md px-2 py-2 text-sm text-(--gray-800) hover:bg-(--gray-50) dark:text-(--gray-100) dark:hover:bg-(--blue-800)">
                {{ $text }}
                @if ($isActive)
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 12 4 4L19 6" /></svg>
                @endif
            </a>
        @endforeach
    </div>
</details>
@endif
