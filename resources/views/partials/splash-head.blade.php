{{--
    Splash saat aplikasi dibuka (sekali per sesi tab/PWA): latar biru dengan logo,
    lalu halaman muncul lewat lingkaran yang membesar dari tengah (circular reveal).
    Ditulis langsung di HTML agar tampil sebelum JS dan CSS aplikasi termuat.
--}}
<style>
    #splash { display: none; }
    html.splash, html.splash body { background-color: #1558d4; }
    html.splash #splash {
        position: fixed; inset: 0; z-index: 1; display: grid; place-items: center;
        background-color: #1558d4;
    }
    /* Halaman di atas splash, terpotong lingkaran yang berpusat di tengah layar (bukan tengah halaman yang panjang). */
    html.splash #app {
        position: relative; z-index: 2; min-height: 100dvh; background-color: #ebf0f8;
        clip-path: circle(0px at 50% var(--splash-cy, 50vh));
    }
    html.splash-reveal #app {
        clip-path: circle(var(--splash-r) at 50% var(--splash-cy, 50vh));
        transition: clip-path 820ms cubic-bezier(0.7, 0, 0.18, 1);
    }

    .splash-mark { position: relative; display: grid; place-items: center; width: 7.5rem; height: 7.5rem; }
    .splash-disc {
        display: grid; place-items: center; width: 100%; height: 100%; border-radius: 50%;
        background: #fff; box-shadow: 0 12px 32px rgb(6 30 80 / 0.28);
        animation: splash-in 760ms cubic-bezier(0.34, 1.5, 0.5, 1) both;
    }
    .splash-disc img { width: 64%; height: auto; }
    .splash-ring {
        position: absolute; inset: 0; border-radius: 50%; border: 2px solid rgb(255 255 255 / 0.55);
        animation: splash-ring 1300ms cubic-bezier(0.2, 0.7, 0.2, 1) 260ms both;
    }
    /* Logo ikut membesar dan memudar saat lingkaran halaman terbuka. */
    html.splash-reveal .splash-mark { animation: splash-out 520ms cubic-bezier(0.4, 0, 0.6, 1) both; }

    @keyframes splash-in { from { transform: scale(0.55); opacity: 0; } to { transform: scale(1); opacity: 1; } }
    @keyframes splash-ring { from { transform: scale(1); opacity: 1; } to { transform: scale(2.1); opacity: 0; } }
    @keyframes splash-out { to { transform: scale(1.18); opacity: 0; } }
</style>
<script>
    (function () {
        var KEY = 'presensi:splash';
        try {
            if (sessionStorage.getItem(KEY) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            sessionStorage.setItem(KEY, '1');
        } catch (e) { return; }

        var html = document.documentElement;
        var meta = document.querySelector('meta[name="theme-color"]');
        var start = performance.now();
        html.classList.add('splash');
        html.style.setProperty('--splash-cy', innerHeight / 2 + 'px');
        if (meta) meta.content = '#1558D4';

        var MIN = 1150; // logo selesai masuk dan cincinnya sempat terlihat
        var done = false;
        function reveal() {
            if (done) return;
            done = true;
            // Jari-jari tepat sampai sudut layar, agar laju lingkaran sesuai yang terlihat.
            html.style.setProperty('--splash-r', Math.ceil(Math.hypot(innerWidth, innerHeight) / 2) + 'px');
            requestAnimationFrame(function () {
                html.classList.add('splash-reveal');
                if (meta) meta.content = '#EBF0F8';
                setTimeout(function () {
                    html.classList.remove('splash', 'splash-reveal');
                    html.style.removeProperty('--splash-r');
                    html.style.removeProperty('--splash-cy');
                    var el = document.getElementById('splash');
                    if (el) el.remove();
                }, 860);
            });
        }
        function whenReady() {
            var wait = Math.max(0, MIN - (performance.now() - start));
            var fonts = document.fonts ? document.fonts.ready : Promise.resolve();
            fonts.then(function () { setTimeout(function () { requestAnimationFrame(function () { requestAnimationFrame(reveal); }); }, wait); });
        }
        // Tunggu React selesai menggambar halaman pertama ke #app.
        document.addEventListener('DOMContentLoaded', function () {
            var app = document.getElementById('app');
            if (!app || app.firstElementChild) return whenReady();
            var mo = new MutationObserver(function () {
                if (app.firstElementChild) { mo.disconnect(); whenReady(); }
            });
            mo.observe(app, { childList: true });
        });
        setTimeout(reveal, 6000); // cadangan bila JS aplikasi gagal termuat
    })();
</script>
