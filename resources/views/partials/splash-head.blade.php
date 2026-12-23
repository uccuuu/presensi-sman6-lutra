{{--
    Splash saat aplikasi dibuka (sekali per sesi tab/PWA): latar biru dengan logo,
    lalu halaman muncul lewat lingkaran yang membesar dari tengah (circular reveal).
    Ditulis langsung di HTML agar tampil sebelum JS dan CSS aplikasi termuat.
--}}
<link rel="preload" as="image" href="/images/logo-sekolah.png?v=2">
<style>
    #splash { display: none; }
    html.splash, html.splash body { background-color: #2a73f5; }
    html.splash #splash {
        position: fixed; inset: 0; z-index: 1; display: grid; place-items: center;
        background-color: #2a73f5;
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

    .splash-mark { position: relative; display: grid; place-items: center; width: 10rem; height: 10rem; }
    /* Logo tanpa latar; bayangan tipis memisahkannya dari biru. */
    .splash-logo {
        width: 100%; height: auto; filter: drop-shadow(0 8px 18px rgb(6 30 80 / 0.3));
        /* Satu gerakan: dari sangat kecil membesar melewati ukuran asli, memantul,
           lalu berhenti tepat di ukuran asli sebelum lingkaran terbuka. */
        animation: splash-in 1200ms linear both;
    }
    /* Logo ikut membesar dan memudar saat lingkaran halaman terbuka. */
    html.splash-reveal .splash-mark { animation: splash-out 520ms cubic-bezier(0.4, 0, 0.6, 1) both; }

    @keyframes splash-in {
        0% { transform: scale(0.05); opacity: 0; animation-timing-function: cubic-bezier(0.33, 0, 0.2, 1); }
        15% { opacity: 1; }
        42% { transform: scale(1.18); animation-timing-function: cubic-bezier(0.45, 0, 0.55, 1); }
        60% { transform: scale(0.9); animation-timing-function: cubic-bezier(0.45, 0, 0.55, 1); }
        75% { transform: scale(1.06); animation-timing-function: cubic-bezier(0.45, 0, 0.55, 1); }
        88% { transform: scale(0.98); animation-timing-function: cubic-bezier(0.45, 0, 0.55, 1); }
        100% { transform: scale(1); opacity: 1; }
    }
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
        if (meta) meta.content = '#2A73F5';

        // Total sekitar 3 detik (lazimnya 2-3 detik): tumbuh sambil memantul 1,2 s, logo diam,
        // lalu reveal 0,82 s mulai di 2,2 s.
        var MIN = 2200;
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
        setTimeout(reveal, 3200); // batas: splash tidak pernah lebih dari sekitar 4 detik
    })();
</script>
