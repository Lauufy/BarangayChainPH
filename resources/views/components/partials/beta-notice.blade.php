@props(['document' => null])

@if ($document ? $document->isBeta() : config('app.permit_mode') === 'beta')
    <aside aria-label="Beta testing" {{ $attributes->class('border-y border-amber-200 bg-amber-50 px-3 py-2 text-center text-xs leading-5 text-amber-950 sm:text-sm dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100') }}>
        <strong>{{ $document ? 'Beta document' : 'Beta testing environment' }}</strong>
        <span class="block sm:inline">{{ $document ? 'Use this copy for evaluation only.' : 'Permits issued here are for testing only.' }} Beta documents cannot be used for official transactions.</span>
    </aside>
@endif
