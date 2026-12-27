import { router } from '@inertiajs/react';
import { useEffect, useSyncExternalStore } from 'react';

// Jeda sebelum kerangka tampil, agar perpindahan yang cepat tidak berkedip.
const DELAY = 150;

let target: string | null = null;
let timer: number | undefined;
const listeners = new Set<() => void>();

function show(path: string | null) {
    target = path;
    listeners.forEach((listener) => listener());
}

router.on('start', ({ detail: { visit } }) => {
    if (visit.method !== 'get' || visit.async || visit.prefetch) {
        return;
    }
    window.clearTimeout(timer);
    timer = window.setTimeout(() => show(visit.url.pathname), DELAY);
});
router.on('finish', ({ detail: { visit } }) => {
    if (visit.async) {
        return;
    }
    window.clearTimeout(timer);
    if (target) {
        show(null);
    }
});

/** Alamat halaman yang sedang dimuat, atau null. */
export function usePageLoading(): string | null {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        () => target,
    );
}

/** PWA di ponsel sering dibuka lagi dari latar belakang tanpa memuat ulang: ambil data terbaru setelah semenit lebih. */
export function useFreshOnReturn() {
    useEffect(() => {
        let hiddenAt = Infinity;
        const onChange = () => {
            if (document.hidden) {
                hiddenAt = Date.now();
            } else if (Date.now() - hiddenAt > 60_000) {
                router.reload({ onNetworkError: () => false });
            }
        };
        document.addEventListener('visibilitychange', onChange);

        return () => document.removeEventListener('visibilitychange', onChange);
    }, []);
}
