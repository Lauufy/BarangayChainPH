@if ($standalone ?? false)
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $warning['title'] }}</title>
    </head>
    <body>
        <a href="/">Home</a>
@else
    @php($warning = session('error_warning'))
@endif

<dialog id="error-warning" aria-labelledby="error-warning-title" aria-describedby="error-warning-message"
    role="alertdialog" @if ($warning) data-warning @endif
    class="fixed inset-0 m-auto w-[min(26rem,calc(100%-2rem))] rounded-2xl bg-white p-6 text-slate-900 shadow-2xl backdrop:bg-slate-950/55 dark:bg-(--blue-850) dark:text-white">
    <div class="flex items-center gap-3">
        <svg aria-hidden="true" viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor"
            stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0 text-amber-500">
            <path d="M10.3 4a2 2 0 0 1 3.4 0l8 14a2 2 0 0 1-1.7 3H4a2 2 0 0 1-1.7-3zM12 9v4m0 4h.01"/>
        </svg>
        <h2 id="error-warning-title" class="text-xl font-semibold">{{ $warning['title'] ?? '' }}</h2>
    </div>
    <p id="error-warning-message" class="my-5 text-sm leading-6">{{ $warning['message'] ?? '' }}</p>
    <form method="dialog" class="flex justify-end">
        <button type="submit" autofocus
            class="w-full rounded-lg bg-(--blue-700) px-5 py-2.5 font-semibold text-white hover:bg-(--blue-850) focus-visible:ring-2 focus-visible:ring-blue-400 sm:w-auto">Close</button>
    </form>
</dialog>

@if ($standalone ?? false)
    <script nonce="{{ app()->bound('csp-nonce') ? app('csp-nonce') : '' }}">
        document.getElementById('error-warning').showModal();
    </script>
    </body>
    </html>
@endif
