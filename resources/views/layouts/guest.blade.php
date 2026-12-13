<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">

    <title>@yield('title', 'Authentication') | BarangayChain PH</title>

    <link rel="icon" type="image/png" href="{{ asset('img/branding/barangaychain-lg1.png') }}">

    {{-- Follow the saved theme (set by the toggle on other pages) before first paint --}}
    <script>
        try {
            const t = localStorage.getItem('theme');
            document.documentElement.classList.toggle('dark', t ? t === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches);
        } catch (e) {}
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-dvh overflow-x-clip bg-(--white) text-(--gray-900) antialiased [-webkit-text-size-adjust:100%] transition-colors duration-300 dark:bg-(--blue-850) dark:text-(--gray-50)">

    <div class="grid min-h-dvh grid-cols-1 lg:grid-cols-2">

        {{-- Form column --}}
        <div class="flex min-w-0 flex-col
                    pl-[max(1rem,env(safe-area-inset-left))]
                    pr-[max(1rem,env(safe-area-inset-right))]
                    pb-[max(1.5rem,env(safe-area-inset-bottom))]
                    sm:px-6 lg:px-10">

            {{-- Back navigation (in flow, so it never overlaps the form on short screens) --}}
            <header class="pt-[max(1.25rem,env(safe-area-inset-top))] sm:pt-6">
                <x:navigation.back-nav />
            </header>

            {{-- Authentication form --}}
            <main class="flex flex-1 items-center py-6 sm:py-10">
                <div class="mx-auto w-full max-w-md">
                    @yield('content')
                </div>
            </main>
        </div>

        {{-- Journey panel: desktop only, stays pinned while the form scrolls --}}
        <aside class="hidden min-w-0 lg:sticky lg:top-0 lg:flex lg:h-dvh lg:items-stretch lg:overflow-hidden">
            @yield('panel')
        </aside>

    </div>

    <x:feedbacks.toast />

    <x-feedbacks.error-modal />
</body>

</html>