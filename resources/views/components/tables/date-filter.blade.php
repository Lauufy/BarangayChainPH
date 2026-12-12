@props(['action', 'params', 'from' => 'from', 'to' => 'to', 'legacy' => null, 'legacyKeys' => [], 'clearKeys' => [], 'align' => 'left'])

@php
    $exclude = [$from, $to, ...$legacyKeys];
    $start = old($from, $params[$from] ?? $legacy['from'] ?? '');
    $end = old($to, $params[$to] ?? $legacy['to'] ?? '');
    $clear = url()->query($action, \Illuminate\Support\Arr::except($params, [...$exclude, ...$clearKeys]));
    $invalid = $errors->hasAny([$from, $to]);
@endphp

<details class="relative" data-table-date @if ($invalid) open @endif>
    <summary class="table-control" @if ($start || $end) data-active @endif>
        <svg class="size-4 shrink-0" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
        Date
    </summary>
    <form method="GET" action="{{ $action }}" data-table-date-form aria-label="Filter by date (PHT)"
        @class(['absolute z-30 mt-2 grid w-56 max-w-[85vw] gap-3 rounded-lg border border-slate-200 bg-white p-3 shadow-lg dark:border-slate-700 dark:bg-slate-900', 'left-0' => $align === 'left', 'right-0' => $align === 'right', 'left-0 sm:left-auto sm:right-0' => $align === 'responsive'])>
        <x-tables.query-fields :params="$params" :except="$exclude" />
        @foreach ([$from => ['From', $start], $to => ['To', $end]] as $name => [$label, $value])
            <label class="grid gap-1 text-sm font-medium text-slate-700 dark:text-slate-200">
                {{ $label }}
                <input type="date" name="{{ $name }}" value="{{ is_string($value) ? $value : '' }}"
                    min="{{ $name === $to && is_string($start) && $start !== '' ? $start : '0001-01-02' }}" max="9999-12-30"
                    @if ($name === $from) data-date-from @else data-date-to @endif
                    @error($name) aria-invalid="true" @enderror
                    class="table-date-input h-10 w-full min-w-0 appearance-none rounded-lg border border-slate-300 bg-white px-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100 aria-invalid:border-rose-600">
                @error($name)<span class="text-xs text-rose-700 dark:text-rose-300" role="alert">{{ $message }}</span>@enderror
            </label>
        @endforeach
        <div class="flex items-center justify-between gap-2">
            <a href="{{ $clear }}" class="rounded px-2 py-1 text-sm underline underline-offset-2">Clear</a>
            <x-form.button type="submit" color="blue" class="h-9 py-0!" loading-text="Applying…">Apply</x-form.button>
        </div>
    </form>
</details>
