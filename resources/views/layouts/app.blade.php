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

<body class="flex min-h-dvh flex-col overflow-x-clip bg-(--white) text-(--gray-900) antialiased [-webkit-text-size-adjust:100%] transition-colors duration-300 dark:bg-(--blue-850) dark:text-(--gray-50)">

    {{-- Shared horizontal padding keeps the header and form aligned and clear of notches --}}
    <header class="w-full
                   pl-[max(1rem,env(safe-area-inset-left))]
                   pr-[max(1rem,env(safe-area-inset-right))]
                   pt-[max(0.5rem,env(safe-area-inset-top))]
                   sm:px-6 sm:pt-4">
        <x:navigation.back-nav />
    </header>

    <main class="flex min-w-0 flex-1 items-center justify-center
                 pl-[max(1rem,env(safe-area-inset-left))]
                 pr-[max(1rem,env(safe-area-inset-right))]
                 pb-[max(4rem,env(safe-area-inset-bottom))]
                 pt-2 sm:px-6 sm:pb-16 sm:pt-4">
        <div class="w-full max-w-md">
            @yield('content')
        </div>
    </main>

    <x:feedbacks.toast />

    <x-feedbacks.error-modal />
</body>

</html>