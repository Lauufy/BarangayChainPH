@props(['document' => null])

@if ($document?->isBeta())
    <aside {{ $attributes->class('bg-slate-100 px-3 py-2 text-center text-xs leading-5 text-slate-800 sm:text-sm dark:bg-slate-800 dark:text-slate-100') }}>
        <strong>Non-official document.</strong> Not valid for official transactions.
    </aside>
@endif
