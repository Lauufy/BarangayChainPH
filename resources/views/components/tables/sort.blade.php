@props(['action', 'params', 'selected' => null])

<form method="GET" action="{{ $action }}" data-table-query aria-label="Sort table" class="flex items-center gap-2">
    <x-tables.query-fields :params="$params" :except="['sort']" />
    <span class="relative inline-flex">
        <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M8 4v16m-4-4 4 4 4-4M16 20V4m-4 4 4-4 4 4"/></svg>
        <select name="sort" aria-label="Sort by date" data-table-query-select class="table-control appearance-none pl-9!">
            <option value="newest" @selected(!in_array($selected ?? $params['sort'] ?? null, ['oldest', 'asc'], true))>Newest</option>
            <option value="oldest" @selected(in_array($selected ?? $params['sort'] ?? null, ['oldest', 'asc'], true))>Oldest</option>
        </select>
    </span>
    <noscript><button type="submit" class="text-sm underline">Apply sort</button></noscript>
</form>
