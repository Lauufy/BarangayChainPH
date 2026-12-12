@props(['action', 'url' => null, 'params' => [], 'value' => '', 'placeholder' => 'Search', 'label' => 'Search table'])

<form method="GET" action="{{ $action }}" role="search" data-live-query-form
    @if ($url) data-live-query-url="{{ $url }}" @endif
    class="relative w-full sm:w-auto">
    <x-tables.query-fields :params="$params" :except="['search']" />
    <x-tables.search name="search" :value="$value" :label="$label" :placeholder="$placeholder" :max-length="120"
        class="group-aria-busy/query:[&_span>svg]:invisible" />
    <span role="status" class="pointer-events-none absolute top-0 left-3.5 hidden h-10 items-center text-slate-500 group-aria-busy/query:inline-flex dark:text-slate-400">
        <x-loading-indicator />
        <span class="sr-only">Searching…</span>
    </span>
    <p data-live-query-error hidden role="alert" class="mt-1 text-sm text-rose-700 dark:text-rose-300">
        Could not update results. Press Enter to search.
    </p>
</form>
