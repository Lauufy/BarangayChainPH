@props(['lines' => 3])

<div {{ $attributes->merge([
    'class' => 'space-y-3',
    'aria-hidden' => 'true',
]) }}>
    @for ($line = 0; $line < (int) $lines; $line++)
        <div @class([
            'h-4 rounded bg-slate-200 motion-safe:animate-pulse motion-reduce:animate-none dark:bg-slate-800',
            'w-full' => $line < (int) $lines - 1,
            'w-2/3' => $line === (int) $lines - 1,
        ])></div>
    @endfor
</div>
