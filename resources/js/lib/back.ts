import { router } from '@inertiajs/react';

// Tombol kembali di header harus kembali ke halaman asal (Jadwal -> Notifikasi -> Jadwal).
// Dua sumber, dipakai berurutan:
// 1. Riwayat peramban: jumlah langkah di dalam aplikasi sejak halaman dimuat (depth).
//    Langkah dihitung dari kunjungan yang benar-benar dimulai (event start) dan mengganti URL;
//    halaman awal tidak punya event start, jadi tidak terhitung kapan pun modul ini dimuat.
// 2. Catatan asal di sessionStorage (URL -> URL asal). Tetap ada walau halaman dimuat ulang
//    penuh (muat ulang, aset baru setelah build, PWA dibuka ulang), saat depth kembali 0.
// Alamat cadangan halaman (mis. beranda) hanya dipakai bila keduanya tidak ada.
const KEY = 'presensi:asal';
const MAX_AGE = 30 * 60 * 1000; // catatan asal lebih dari 30 menit dianggap basi

type Origins = Record<string, { from: string; at: number }>;

let depth = 0;
let popping = false;
let pushing = false;
let current =
    typeof window === 'undefined'
        ? ''
        : window.location.pathname + window.location.search;

function readOrigins(): Origins {
    try {
        return JSON.parse(sessionStorage.getItem(KEY) ?? '{}') as Origins;
    } catch {
        return {};
    }
}

function remember(to: string, from: string) {
    try {
        // Simpan 20 catatan terbaru saja.
        const entries = Object.entries(readOrigins())
            .filter(([url]) => url !== to)
            .slice(-19);
        sessionStorage.setItem(
            KEY,
            JSON.stringify(
                Object.fromEntries([
                    ...entries,
                    [to, { from, at: Date.now() }],
                ]),
            ),
        );
    } catch {
        // sessionStorage bisa ditolak (mode privat); tombol kembali tetap memakai riwayat atau alamat cadangan.
    }
}

if (typeof window !== 'undefined') {
    window.addEventListener('popstate', () => {
        popping = true;
    });
    router.on('start', (event) => {
        pushing = !event.detail.visit.replace;
    });
    router.on('navigate', (event) => {
        const next = event.detail.page.url;

        if (popping) {
            // shortcut: tombol maju peramban juga terbaca mundur; akibatnya hanya tombol kembali memakai catatan asal.
            depth = Math.max(0, depth - 1);
        } else if (pushing && next !== current) {
            // Inertia mengganti (bukan menambah) entri riwayat bila URL tujuan sama dengan URL sekarang.
            depth++;
            remember(next, current);
        }

        popping = false;
        pushing = false;
        current = next;
    });
}

/** Ada langkah riwayat di dalam aplikasi: tombol kembali cukup memakai history.back(). */
export function canGoBack(): boolean {
    return depth > 0;
}

/** Tujuan tombol kembali bila riwayat kosong: halaman asal yang tercatat, atau alamat cadangan. */
export function backHref(url: string, fallback: string): string {
    const origin =
        typeof window === 'undefined' ? undefined : readOrigins()[url];

    return origin && Date.now() - origin.at < MAX_AGE ? origin.from : fallback;
}
