<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        {{-- Aplikasi hanya bertema terang (DESIGN.md). --}}
        <meta name="color-scheme" content="light">
        <meta name="theme-color" content="#EBF0F8">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="Presensi SMAN 6">
        <style nonce="{{ Vite::cspNonce() }}">html { background-color: #EBF0F8; }</style>

        @include('partials.splash-head')

        <link rel="manifest" href="/manifest.webmanifest">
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
                <img class="splash-logo" src="/images/logo-sekolah.png?v=2" width="512" height="536" alt="">
                <script nonce="{{ Vite::cspNonce() }}">
                    (function (img) {
                        if (!window.__splashGo) return;
                        var ready = img.decode ? img.decode() : Promise.resolve();
                        ready.catch(function () {}).then(function () { requestAnimationFrame(window.__splashGo); });
                    })(document.currentScript.previousElementSibling);
                </script>
            </div>
        </div>
        <x-inertia::app />
    </body>
</html>
