<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Aplikasi hanya bertema terang (DESIGN.md). --}}
        <meta name="color-scheme" content="light">
        <meta name="theme-color" content="#EBF0F8">
        <style>html { background-color: #EBF0F8; }</style>

        @include('partials.splash-head')

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">


        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <div id="splash" aria-hidden="true">
            <div class="splash-mark">
                <span class="splash-ring"></span>
                <div class="splash-disc"><img src="/images/logo-sekolah.png" width="109" height="114" alt=""></div>
            </div>
        </div>
        <x-inertia::app />
    </body>
</html>
