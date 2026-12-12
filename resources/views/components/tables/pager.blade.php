{{--
    Pager: "Showing [n] items per page" on the left, arrows / numbers on the right.
    Props: paginator, perPageOptions, perPageModel.
--}}
@props([
    'paginator' => null,
    'perPageOptions' => [10, 15, 25, 50],
    'perPageModel' => null,
    'previousLabel' => 'Previous page',
    'nextLabel' => 'Next page',
    'queryParams' => null,
])

@php
    $adminTable = request()->routeIs('admin.*');
    $iChevron = '<svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
    $iPrev = '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>';
    $iNext = '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>';
@endphp

@if ($paginator)
    <div class="flex items-center justify-between gap-1 px-2 py-3 text-sm text-slate-500 dark:text-slate-400 sm:gap-3 sm:px-4 border-t border-slate-200 dark:border-slate-700">
        {{-- Left: Showing [n] items per page --}}
        <div>
            @if (count($perPageOptions))
                <form method="GET" class="flex items-center gap-2"
                    @if ($perPageModel) onsubmit="return false"
                    @elseif ($queryParams !== null) action="{{ $paginator->path() }}" data-table-query @endif>
                    @unless ($perPageModel)
                        @foreach ($queryParams === null ? request()->except($adminTable ? ['per_page', $paginator->getPageName()] : ['per_page', 'page', 'search']) : \Illuminate\Support\Arr::except($queryParams, 'per_page') as $k => $v)
                            @if (is_scalar($v))
                                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                            @endif
                        @endforeach
                    @endunless
                    <label for="per-page-{{ $perPageModel ?? 'select' }}">Showing</label>
                    <span class="relative">
                        <select id="per-page-{{ $perPageModel ?? 'select' }}"
                            class="h-8 appearance-none rounded-lg border border-slate-200 bg-white {{ $adminTable ? 'px-3' : 'pl-3 pr-7' }} text-sm font-medium text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500/30"
                            @if ($perPageModel) wire:model.live="{{ $perPageModel }}"
                            @else name="per_page" @if ($queryParams === null) onchange="this.form.submit()" @else data-table-query-select @endif @endif>
                            @foreach ($perPageOptions as $n)
                                <option value="{{ $n }}" @selected(!$perPageModel && (int) request('per_page', $paginator->perPage()) === $n)>{{ $n }}</option>
                            @endforeach
                        </select>
                        @unless ($adminTable)
                            <span class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-slate-500 dark:text-slate-400">{!! $iChevron !!}</span>
                        @endunless
                    </span>
                    @if ($queryParams !== null)
                        <noscript><button type="submit" class="underline">Apply</button></noscript>
                    @endif
                </form>
            @endif
        </div>

        {{-- Right: <  1 2 3 ... 6  > --}}
        @if ($paginator->lastPage() >= 1)
            @php
                $current = $paginator->currentPage();
                $last = $paginator->lastPage();
                $show = collect([1, 2, 3, $last - 1, $last, $current - 1, $current, $current + 1])
                    ->filter(fn($n) => $n >= 1 && $n <= $last)->unique()->sort()->values();

                $nav = 'grid size-9 place-items-center rounded-lg border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 dark:focus-visible:ring-blue-500';
                $on = 'border-slate-200 bg-white text-slate-900 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800';
                $off = 'cursor-not-allowed border-slate-200 bg-white text-slate-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-600';
                $num = 'grid size-8 place-items-center rounded-md text-sm transition';
            @endphp

            <nav class="flex shrink-0 items-center gap-1 sm:flex-wrap sm:gap-1.5" aria-label="Pagination">
                @if ($paginator->onFirstPage())
                    <span class="{{ $nav }} {{ $off }}">{!! $iPrev !!}</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" aria-label="{{ $previousLabel }}" class="{{ $nav }} {{ $on }}">{!! $iPrev !!}</a>
                @endif

                <div class="flex items-center gap-1 sm:mx-1">
                    @foreach ($show as $i => $n)
                        @if ($i > 0 && $n - $show[$i - 1] > 1)
                            <span class="hidden px-1 sm:inline text-slate-400 dark:text-slate-500" aria-hidden="true">...</span>
                        @endif
                        @if ($n === $current)
                            <span aria-current="page" class="{{ $num }} bg-blue-600 font-semibold text-white">{{ $n }}</span>
                        @else
                            <a href="{{ $paginator->url($n) }}" class="max-sm:hidden {{ $num }} text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ $n }}</a>
                        @endif
                    @endforeach
                </div>

                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" aria-label="{{ $nextLabel }}" class="{{ $nav }} {{ $on }}">{!! $iNext !!}</a>
                @else
                    <span class="{{ $nav }} {{ $off }}">{!! $iNext !!}</span>
                @endif
            </nav>
        @endif
    </div>
@endif
