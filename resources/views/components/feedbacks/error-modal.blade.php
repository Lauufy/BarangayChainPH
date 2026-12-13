@if ($standalone ?? false)
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $warning['title'] }}</title>
        @if (is_file(public_path('build/manifest.json')))
            @vite('resources/css/app.css')
        @endif
    </head>
    <body>
        <a href="/">Home</a>
@else
    @php($warning = session('error_warning'))
@endif

<dialog id="error-warning" aria-labelledby="error-warning-title" aria-describedby="error-warning-message"
    role="alertdialog" @if ($warning) data-warning @endif
    class="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-[25rem] overflow-y-auto rounded-lg border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-slate-950/50 dark:border-white/10 dark:bg-(--blue-850) dark:text-white">
    <form method="dialog">
        <header class="flex items-center gap-3">
            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-red-50 text-red-600 ring-4 ring-red-50/60 dark:bg-red-400/10 dark:text-red-300 dark:ring-red-400/5">
                <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none"
                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.3 4a2 2 0 0 1 3.4 0l8 14a2 2 0 0 1-1.7 3H4a2 2 0 0 1-1.7-3zM12 9v4m0 4h.01"/>
                </svg>
            </span>
            <h2 id="error-warning-title" class="min-w-0 flex-1 text-base font-semibold leading-snug">{{ $warning['title'] ?? '' }}</h2>
            <button type="submit" aria-label="Close warning"
                class="-mr-2 grid size-9 shrink-0 place-items-center rounded-md text-slate-500 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-blue-500 dark:text-slate-300 dark:hover:bg-white/10">
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                    <path d="m6 6 12 12M18 6 6 18"/>
                </svg>
            </button>
        </header>

        <p id="error-warning-message" class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-200">{{ $warning['message'] ?? '' }}</p>
        <code data-error-code
            class="mt-3 block break-words font-mono text-xs leading-5 text-slate-500 dark:text-slate-300">{{ $warning['code'] ?? '' }}</code>

        <footer class="mt-3 flex justify-end border-t border-slate-200 pt-4 dark:border-white/10">
            <button type="submit" autofocus
                class="min-h-10 min-w-28 rounded-md bg-red-600 px-5 text-sm font-semibold text-white hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500">Close</button>
        </footer>
    </form>
</dialog>

<script nonce="{{ app()->bound('csp-nonce') ? app('csp-nonce') : '' }}">
    (() => {
        const dialog = document.getElementById('error-warning');
        const first = dialog.querySelector('button');
        const last = dialog.querySelector('[autofocus]');
        dialog.addEventListener('keydown', event => {
            if (event.key !== 'Tab' || event.ctrlKey || event.altKey || event.metaKey) return;
            const boundary = event.shiftKey ? first : last;
            if (document.activeElement === boundary) {
                event.preventDefault();
                (event.shiftKey ? last : first).focus();
            }
        });
        @if ($standalone ?? false)
            dialog.showModal();
        @endif
    })();
</script>

@if ($standalone ?? false)
    </body>
    </html>
@endif
