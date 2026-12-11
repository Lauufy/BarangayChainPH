@props(['share', 'color' => 'bg-blue-600 dark:bg-blue-400'])

<span {{ $attributes->class('block h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-white/10') }} aria-hidden="true">
    <span class="{{ $color }} block h-full rounded-full" style="width: {{ min(100, max(0, $share)) }}%"></span>
</span>
