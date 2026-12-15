@props(['document' => null])

@if ($document?->isBeta())
    <p {{ $attributes->class('text-xs text-slate-600 dark:text-slate-300') }}>Document type: Test record</p>
@endif
