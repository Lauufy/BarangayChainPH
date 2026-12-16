@props([
    'label',
    'icon',
    'href' => null,
    'textOnly' => false,
    'iconOnly' => false,
    'action' => null,
    'method' => 'POST',
    'variant' => 'default',
    'confirm' => null,
    'confirmTitle' => 'Confirm action',
    'confirmLabel' => 'Confirm',
    'cancelLabel' => 'Cancel',
    'confirmVariant' => 'default',
])

@php
    $inner =
        [
            'power' => '<path d="M12 2v10M6 5a9 9 0 1 0 12 0"/>',
            'circle-slash' => '<circle cx="12" cy="12" r="10"/><path d="M5 5l14 14"/>',
            'circle-check' => '<circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/>',
            'wallet' => '<rect x="3" y="5" width="18" height="15" rx="3"/><path d="M4 10h16M7 15h4"/>',
            'user-check' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m14-10 2 2 4-4"/><circle cx="9" cy="7" r="4"/>',
            'file-search' =>
                '<path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M4.268 21a2 2 0 0 0 1.727 1H18a2 2 0 0 0 2-2V7l-5-5H6a2 2 0 0 0-2 2v3"/><path d="m9 18-1.5-1.5"/><circle cx="5" cy="14" r="3"/>',
            'pencil' =>
                '<path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z"/>',
            'trash' =>
                '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/>',
            'shield' =>
                '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
            'sliders' => '<path d="M3 7h4m6 0h8M3 17h10m6 0h2"/><circle cx="10" cy="7" r="3"/><circle cx="16" cy="17" r="3"/>',
            'x' => '<path d="m6 6 12 12M18 6 6 18"/>',
            'reissue' =>
                '<path d="M10 22H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9l6 6v2M14 2v6h6M7 12h4M7 16h2"/><path d="M22 17a5 5 0 1 0-1.5 3.6M22 13v4h-4"/>',
            'message' =>
                '<path d="M22 17a2 2 0 0 1-2 2H6.828a2 2 0 0 0-1.414.586l-2.202 2.202A.71.71 0 0 1 2 21.286V5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2z"/>',
            'download' =>
                '<path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/>',
        ][$icon] ?? '';

    // Hidden when this is the only action in its container (text is shown instead)
    $svg =
        '<svg class="block size-4.5 shrink-0 group-only/action:hidden" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' .
        $inner .
        '</svg>';

    $colors = [
        'user-check' =>
            'bg-sky-50 text-sky-700 hover:bg-sky-100 dark:bg-sky-500/10 dark:text-sky-300 dark:hover:bg-sky-500/20',
        'file-search' =>
            'bg-sky-50 text-sky-700 hover:bg-sky-100 dark:bg-sky-500/10 dark:text-sky-300 dark:hover:bg-sky-500/20',
        'pencil' =>
            'bg-amber-50 text-amber-700 hover:bg-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20',
        'trash' =>
            'bg-rose-50 text-rose-600 hover:bg-rose-100 dark:bg-rose-500/10 dark:text-rose-300 dark:hover:bg-rose-500/20',
        'shield' =>
            'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:bg-emerald-500/20',
        'sliders' =>
            'bg-orange-50 text-orange-700 hover:bg-orange-100 dark:bg-orange-500/10 dark:text-orange-300 dark:hover:bg-orange-500/20',
        'message' =>
            'bg-violet-50 text-violet-700 hover:bg-violet-100 dark:bg-violet-500/10 dark:text-violet-300 dark:hover:bg-violet-500/20',
        'download' =>
            'bg-indigo-50 text-indigo-700 hover:bg-indigo-100 dark:bg-indigo-500/10 dark:text-indigo-300 dark:hover:bg-indigo-500/20',

        // Explicit variants still win over the icon color
        'success' =>
            'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:bg-emerald-500/20',
        'danger' =>
            'bg-rose-50 text-rose-600 hover:bg-rose-100 dark:bg-rose-500/10 dark:text-rose-300 dark:hover:bg-rose-500/20',

        // Fallback
        'default' =>
            'bg-slate-100 text-slate-600 hover:bg-slate-200 hover:text-[#17325c] dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700 dark:hover:text-sky-300',
    ];

    $color = $colors[$variant !== 'default' ? $variant : $icon] ?? $colors['default'];
    $isTextLink = $textOnly && $href && ! $action;

    // Icon square by default; widens to a text button when it is the only action
    $btn =
        'inline-flex size-10 shrink-0 items-center justify-center gap-1.5 rounded-md sm:size-8' .
        ' group-only/action:w-auto group-only/action:px-2.5 group-only/action:text-xs group-only/action:font-semibold group-only/action:whitespace-nowrap' .
        ' sm:group-only/action:w-auto' .
        ' transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 ' .
        $color;
@endphp

<div class="tbl-row-action group {{ $iconOnly ? '' : 'group/action' }} relative inline-flex items-center justify-center">
    @if ($action)
        <form action="{{ $action }}" method="POST" class="m-0 flex items-center justify-center"
            @if ($confirm)
                data-confirm-title="{{ $confirmTitle }}"
                data-confirm-text="{{ $confirm }}"
                data-confirm-label="{{ $confirmLabel }}"
                data-cancel-label="{{ $cancelLabel }}"
                data-confirm-variant="{{ $confirmVariant }}"
                onsubmit="event.preventDefault(); var form = this; tConfirmation({ title: form.dataset.confirmTitle, text: form.dataset.confirmText, confirmLabel: form.dataset.confirmLabel, cancelLabel: form.dataset.cancelLabel, confirmVariant: form.dataset.confirmVariant }).then(function (ok) { if (ok) form.submit(); }); return false;"
            @endif>
            @csrf
            @if (strtoupper($method) !== 'POST')
                @method($method)
            @endif
            <button type="submit" aria-label="{{ $label }}" {{ $attributes->class($btn) }}>
                {!! $svg !!}
                @unless ($iconOnly)<span class="tbl-action-label group-only/action:inline!">{{ $label }}</span>@endunless
            </button>
        </form>
    @elseif ($isTextLink)
        <a href="{{ $href }}" {{ $attributes->class(['inline-flex min-h-10 items-center justify-center whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 sm:min-h-8', $color]) }}>
            {{ $label }}
        </a>
    @elseif ($href)
        <a href="{{ $href }}" aria-label="{{ $label }}" {{ $attributes->class($btn) }}>
            {!! $svg !!}
            @unless ($iconOnly)<span class="tbl-action-label group-only/action:inline!">{{ $label }}</span>@endunless
        </a>
    @else
        <button aria-label="{{ $label }}" {{ $attributes->merge(['type' => 'button'])->class($btn) }}>
            {!! $svg !!}
            @unless ($iconOnly)<span class="tbl-action-label group-only/action:inline!">{{ $label }}</span>@endunless
        </button>
    @endif

    @unless ($isTextLink)
        {{-- w-max keeps the tooltip sized to its text. Not needed when the text is already visible. --}}
        <span aria-hidden="true"
            class="tbl-tooltip group-only/action:hidden! pointer-events-none absolute -top-8 left-1/2 z-10 w-max -translate-x-1/2 whitespace-nowrap rounded bg-slate-900 px-2 py-1 text-xs font-medium text-white opacity-0 transition group-focus-within:opacity-100 group-hover:opacity-100 dark:bg-slate-100 dark:text-slate-900">{{ $label }}</span>
    @endunless
</div>
