@props([
    'rows' => 5,
    'cols' => 4,
])

<div {{ $attributes->merge([
    'class' => 'w-full overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900',
    'aria-hidden' => 'true',
]) }}>
    <div class="grid border-b border-slate-200 dark:border-slate-700"
        style="grid-template-columns: repeat({{ (int) $cols }}, minmax(0, 1fr));">
        @for ($column = 0; $column < (int) $cols; $column++)
            <div class="px-4 py-3">
                <div class="h-3 w-20 max-w-full rounded bg-slate-200 motion-safe:animate-pulse motion-reduce:animate-none dark:bg-slate-800"></div>
            </div>
        @endfor
    </div>
    @for ($row = 0; $row < (int) $rows; $row++)
        <div class="grid border-b border-slate-100 last:border-b-0 dark:border-slate-800"
            style="grid-template-columns: repeat({{ (int) $cols }}, minmax(0, 1fr));">
            @for ($column = 0; $column < (int) $cols; $column++)
                <div class="px-4 py-4">
                    <div class="h-4 w-24 max-w-full rounded bg-slate-200 motion-safe:animate-pulse motion-reduce:animate-none dark:bg-slate-800"></div>
                </div>
            @endfor
        </div>
    @endfor
</div>
