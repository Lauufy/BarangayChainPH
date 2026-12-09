@props(['label'])

<fieldset {{ $attributes->class('min-w-0 border-t border-(--gray-200) pt-5 dark:border-white/10') }}>
    <legend class="text-xs font-bold uppercase tracking-wide text-(--blue-700) dark:text-(--celadon-500)">{{ $label }}</legend>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        {{ $slot }}
    </div>
</fieldset>
