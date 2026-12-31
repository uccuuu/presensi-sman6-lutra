{{--
    Splash saat aplikasi dibuka (sekali per sesi tab/PWA): latar biru dengan logo,
    lalu halaman muncul lewat lingkaran yang membesar dari tengah (circular reveal).
    Ditulis langsung di HTML agar tampil sebelum JS dan CSS aplikasi termuat.
--}}
<link rel="preload" as="image" fetchpriority="high" imagesrcset="/images/logo-sekolah-160.webp 160w, /images/logo-sekolah-280.webp 280w, /images/logo-sekolah.png?v=2 512w" imagesizes="10rem">
<style nonce="{{ Vite::cspNonce() }}">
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
        transition: clip-path 700ms cubic-bezier(0.7, 0, 0.18, 1);
    }

    .splash-mark { position: relative; display: grid; place-items: center; width: 10rem; height: 10rem; }
    /* Logo tanpa latar; bayangan tipis memisahkannya dari biru. */
    .splash-logo {
        /* Tanpa filter bayangan: filter dilukis ulang tiap frame dan membuat HP tersendat. */
        width: 100%; height: auto; will-change: transform, opacity; backface-visibility: hidden;
        /* Satu gerakan: dari sangat kecil membesar melewati ukuran asli, memantul,
           lalu berhenti tepat di ukuran asli sebelum lingkaran terbuka. */
        animation: splash-in 1150ms linear both, splash-fade 220ms ease-out both;
        animation-play-state: paused;
    }
    /* Mulai bergerak hanya setelah gambar logo siap, agar tidak meloncat di tengah animasi. */
    html.splash-go .splash-logo { animation-play-state: running; }
    .splash-mark { will-change: transform, opacity; }
    /* Logo ikut membesar dan memudar saat lingkaran halaman terbuka. */
    html.splash-reveal .splash-mark { animation: splash-out 520ms cubic-bezier(0.33, 0, 0.67, 1) both; }

    /* Pegas teredam (dihitung, bukan potongan kurva): kecepatan menyambung mulus
       dari tumbuh, memantul, sampai berhenti di ukuran asli. z=0.48, w=6.9 rad/s. */
    @keyframes splash-in {
        0.0% { transform: scale(0.0500); }
        1.92% { transform: scale(0.0634); }
        3.85% { transform: scale(0.1003); }
        5.77% { transform: scale(0.1562); }
        7.69% { transform: scale(0.2267); }
        9.62% { transform: scale(0.3075); }
        11.54% { transform: scale(0.3950); }
        13.46% { transform: scale(0.4857); }
        15.38% { transform: scale(0.5766); }
        17.31% { transform: scale(0.6652); }
        19.23% { transform: scale(0.7494); }
        21.15% { transform: scale(0.8277); }
        23.08% { transform: scale(0.8987); }
        25.0% { transform: scale(0.9616); }
        26.92% { transform: scale(1.0160); }
        28.85% { transform: scale(1.0617); }
        30.77% { transform: scale(1.0987); }
        32.69% { transform: scale(1.1273); }
        34.62% { transform: scale(1.1481); }
        36.54% { transform: scale(1.1617); }
        38.46% { transform: scale(1.1688); }
        40.38% { transform: scale(1.1702); }
        42.31% { transform: scale(1.1667); }
        44.23% { transform: scale(1.1592); }
        46.15% { transform: scale(1.1484); }
        48.08% { transform: scale(1.1353); }
        50.0% { transform: scale(1.1205); }
        51.92% { transform: scale(1.1046); }
        53.85% { transform: scale(1.0883); }
        55.77% { transform: scale(1.0720); }
        57.69% { transform: scale(1.0563); }
        59.62% { transform: scale(1.0414); }
        61.54% { transform: scale(1.0277); }
        63.46% { transform: scale(1.0153); }
        65.38% { transform: scale(1.0044); }
        67.31% { transform: scale(0.9950); }
        69.23% { transform: scale(0.9872); }
        71.15% { transform: scale(0.9810); }
        73.08% { transform: scale(0.9769); }
        75.0% { transform: scale(0.9748); }
        76.92% { transform: scale(0.9746); }
        78.85% { transform: scale(0.9760); }
        80.77% { transform: scale(0.9785); }
        82.69% { transform: scale(0.9818); }
        84.62% { transform: scale(0.9854); }
        86.54% { transform: scale(0.9890); }
        88.46% { transform: scale(0.9922); }
        90.38% { transform: scale(0.9949); }
        92.31% { transform: scale(0.9970); }
        94.23% { transform: scale(0.9985); }
        96.15% { transform: scale(0.9994); }
        98.08% { transform: scale(0.9999); }
        100.0% { transform: scale(1.0000); }
    }
    @keyframes splash-fade { from { opacity: 0; } to { opacity: 1; } }
    @keyframes splash-out { to { transform: scale(1.18); opacity: 0; } }
</style>
<script nonce="{{ Vite::cspNonce() }}">
    (function () {
        var KEY = 'presensi:splash';
        try {
            if (sessionStorage.getItem(KEY) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            sessionStorage.setItem(KEY, '1');
        } catch (e) { return; }

        var html = document.documentElement;
        var meta = document.querySelector('meta[name="theme-color"]');
        var start = performance.now();
        var go;
        var started = new Promise(function (resolve) { go = resolve; });
        // Dipanggil dari body begitu gambar logo selesai didekode: animasi dan hitungan waktu mulai bersamaan.
        window.__splashGo = function () {
            start = performance.now();
            html.classList.add('splash-go');
            go();
        };
        html.classList.add('splash');
        html.style.setProperty('--splash-cy', innerHeight / 2 + 'px');
        if (meta) meta.content = '#2A73F5';

        // Total sekitar 2,25 detik: tumbuh sambil memantul 1,15 s, logo diam 0,4 s,
        // lalu reveal 0,7 s mulai di 1,55 s.
        var MIN = 1550;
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
                    html.classList.remove('splash', 'splash-reveal', 'splash-go');
                    html.style.removeProperty('--splash-r');
                    html.style.removeProperty('--splash-cy');
                    var el = document.getElementById('splash');
                    if (el) el.remove();
                }, 740);
            });
        }
        function whenReady() {
            var fonts = document.fonts ? document.fonts.ready : Promise.resolve();
            Promise.all([fonts, started]).then(function () {
                var wait = Math.max(0, MIN - (performance.now() - start));
                setTimeout(function () {
                    requestAnimationFrame(function () { requestAnimationFrame(reveal); });
                }, wait);
            });
        }
        // Tunggu React selesai menggambar halaman pertama ke #app.
        document.addEventListener('DOMContentLoaded', function () {
            var app = document.getElementById('app');
            if (!app || app.firstElementChild) return whenReady();
            var mo = new MutationObserver(function () {
                if (!app.firstElementChild) return;
                mo.disconnect();
                // Tugas terpisah: membaca document.fonts.ready memaksa hitung tata letak, jangan digabung dengan render React.
                setTimeout(whenReady);
            });
            mo.observe(app, { childList: true });
        });
        setTimeout(reveal, 2300); // batas: splash tidak pernah lebih dari sekitar 3 detik
    })();
</script>
