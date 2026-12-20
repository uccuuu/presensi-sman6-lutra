import { router } from '@inertiajs/react';

// Jumlah langkah riwayat di dalam aplikasi sejak halaman dimuat. Tombol kembali memakai
// riwayat peramban bila halaman ini dibuka dari halaman aplikasi lain (kembali ke halaman asal),
// dan memakai alamat cadangan bila dibuka langsung (tautan notifikasi HP, muat ulang).
let depth = 0;
let length = 0;
let popping = false;
let started = false;

if (typeof window !== 'undefined') {
    length = window.history.length;
    window.addEventListener('popstate', () => {
        popping = true;
    });
    router.on('navigate', () => {
        // Halaman pertama ikut memicu navigate (dan bisa menambah entri riwayat); itu bukan langkah di dalam aplikasi.
        if (!started) {
            started = true;
            length = window.history.length;

            return;
        }

        if (popping) {
            depth = Math.max(0, depth - 1);
            popping = false;
        } else if (window.history.length > length) {
            // shortcut: riwayat peramban berhenti bertambah di 50 entri; setelah itu tombol kembali memakai alamat cadangan.
            depth++;
        }

        length = window.history.length;
    });
}

export function canGoBack(): boolean {
    return depth > 0;
}
