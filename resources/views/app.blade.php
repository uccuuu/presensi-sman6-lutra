<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <meta name="description" content="Sistem Informasi Smanem: presensi harian, sholat, dan kegiatan SMA Negeri 6 Luwu Utara.">

        {{-- Aplikasi hanya bertema terang (DESIGN.md). --}}
        <meta name="color-scheme" content="light">
        <meta name="theme-color" content="#EBF0F8">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="SIMANEM">
        <style nonce="{{ Vite::cspNonce() }}">html { background-color: #EBF0F8; }</style>

        @include('partials.splash-head')

        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">


        {{-- Dua huruf yang dipakai semua halaman; tanpa preload baru diminta setelah React menggambar halaman. --}}
        @foreach (['node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2', 'resources/fonts/material-symbols-rounded-subset.woff2'] as $font)
            <link rel="preload" as="font" type="font/woff2" href="{{ Vite::asset($font) }}" crossorigin>
        @endforeach

        @viteReactRefresh
        @php(Vite::useStyleTagAttributes(['media' => 'print']))
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        {{-- CSS aplikasi tidak menahan splash: dimuat sebagai media print, lalu dipakai setelah siap. app.tsx menunggu __css. --}}
        <script nonce="{{ Vite::cspNonce() }}">
            window.__css = Promise.all(Array.from(document.querySelectorAll('link[media="print"]'), function (link) {
                return new Promise(function (done) {
                    function apply() { link.media = 'all'; done(); }
                    if (link.sheet) apply(); else link.onload = link.onerror = apply;
                });
            }));
        </script>
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <div id="splash" aria-hidden="true">
            <div class="splash-mark">
                <img class="splash-logo" fetchpriority="high" src="/images/logo-sekolah.png?v=2"
                    srcset="/images/logo-sekolah-160.webp 160w, /images/logo-sekolah-280.webp 280w, /images/logo-sekolah.png?v=2 512w" sizes="10rem" width="512" height="536" alt="">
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
