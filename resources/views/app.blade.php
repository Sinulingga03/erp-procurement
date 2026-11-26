<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="color-scheme" content="light">
        <meta name="theme-color" content="#faf9f5">
        {{-- Endpoint pengambil payload halaman Inertia (pengganti atribut data-page) --}}
        <meta name="inertia-boot-url" content="{{ url('/inertia/page') }}">
        <link rel="icon" href="data:,">

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
        <link rel="stylesheet" href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap">

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        {{-- Props halaman tidak lagi ditulis ke HTML. Hanya token sesi (120 detik, sekali pakai). --}}
        <div id="app" data-page-token="{{ app(\App\Support\InertiaPageVault::class)->stash($page ?? []) }}"></div>
    </body>
</html>
