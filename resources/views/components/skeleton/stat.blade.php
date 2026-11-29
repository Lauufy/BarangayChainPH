@props(['class' => ''])

<div {{ $attributes->merge([
    'class' => $class.' min-h-28 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900',
    'aria-hidden' => 'true',
]) }}>
    <div class="motion-safe:animate-pulse motion-reduce:animate-none">
        <div class="h-4 w-28 rounded bg-slate-200 dark:bg-slate-800"></div>
        <div class="mt-3 h-7 w-20 rounded bg-slate-200 dark:bg-slate-800"></div>
        <div class="mt-3 h-3 w-32 max-w-full rounded bg-slate-200 dark:bg-slate-800"></div>
    </div>
</div>
