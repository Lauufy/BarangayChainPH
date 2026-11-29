@props(['height' => 'h-72'])

<div {{ $attributes->merge([
    'class' => $height.' w-full animate-pulse rounded-xl bg-slate-200 motion-reduce:animate-none dark:bg-slate-800',
    'aria-hidden' => 'true',
]) }}></div>
