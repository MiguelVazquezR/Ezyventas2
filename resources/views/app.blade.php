<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('partials.google-tag')

    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="Permissions-Policy" content="unload=*">

    {{-- Applies the saved theme before the first paint so dark mode users never
         see the light shell flash white. Mirrors resources/js/Layouts/composables/layout.js --}}
    <script>
        (function () {
            try {
                var stored = window.localStorage.getItem('ezyventas-theme');
                var isDark = stored
                    ? stored === 'dark'
                    : window.matchMedia('(prefers-color-scheme: dark)').matches;

                if (isDark) {
                    document.documentElement.classList.add('app-dark');
                }

                document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
            } catch (error) {
                // Storage blocked: fall back to the light theme for this visit.
            }
        })();
    </script>

    <title inertia>{{ config('app.name', 'Ezy Ventas') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Krub:wght@200;300;400;500;600;700&display=swap" rel="stylesheet" />

    <!-- Scripts -->
    @routes
    @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
    @inertiaHead

    <link rel="icon" href="/favicon.ico" type="image/x-icon">
    <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
</head>

<body class="font-sans antialiased">
    @inertia
</body>

</html>
