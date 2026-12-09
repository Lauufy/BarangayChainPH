@props(['variant' => 'neutral', 'status' => false])

@php
    $styles = [
        'success' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
        'danger'  => 'bg-rose-50 dark:bg-rose-500/15 dark:text-rose-300 '.($status ? 'text-rose-700' : 'text-rose-600'),
        'warning' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
        'info'    => 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
        'neutral' => 'bg-slate-100 text-slate-600 dark:bg-slate-700/60 dark:text-slate-300',
    ];
@endphp

<span {{ $attributes->class([
    'inline-flex items-center px-2.5 py-1 text-xs font-medium capitalize',
    'max-w-full gap-1.5 rounded-full' => $status,
    'whitespace-nowrap rounded-md' => !$status,
    $styles[$variant] ?? $styles['neutral'],
]) }}>
    @if ($status)
        <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>
