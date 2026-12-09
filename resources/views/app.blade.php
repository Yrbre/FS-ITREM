<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name', 'ITREM') }}</title>
        <link rel="icon" type="image/png" href="{{ asset('images/baracoal-mark.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/baracoal-mark.png') }}">
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=outfit:400,500,600&display=swap" rel="stylesheet">
        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/Pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="bg-canvas font-sans text-body text-ink-2 antialiased">
        @inertia
    </body>
</html>
