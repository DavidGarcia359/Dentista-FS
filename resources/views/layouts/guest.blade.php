<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0B2447">
        <link rel="manifest" href="/manifest.json">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        <title>{{ config('app.name', 'Dental FS') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Tema: antes del CSS para evitar parpadeo. Persiste en localStorage y respeta el sistema. -->
        <script>
            (function () {
                const stored = localStorage.getItem('dentalfs-theme');
                const dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
                document.documentElement.classList.toggle('dark', dark);
            })();
        </script>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased dark:text-gray-100">
        <div class="min-h-screen flex flex-col items-center justify-center gap-6 bg-gradient-to-b from-navy-dark to-navy px-4 py-10 sm:py-16">
            <a href="/" class="focus:outline-none">
                <x-application-logo :with-text="true" size="h-14 w-auto" />
            </a>

            <div class="w-full sm:max-w-md bg-white shadow-xl overflow-hidden sm:rounded-xl dark:bg-night-card">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>