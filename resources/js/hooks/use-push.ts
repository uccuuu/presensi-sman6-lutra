import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { logout } from '@/routes';
import { destroy, store } from '@/routes/push';

type State = 'unsupported' | 'install' | 'denied' | 'off' | 'on' | 'busy';

/** iPhone dan iPad hanya mendukung web push bila aplikasi dibuka dari layar utama (FR-NOTIF-01). */
function needsHomeScreen(): boolean {
    const ios =
        /iPad|iPhone|iPod/.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const standalone =
        window.matchMedia('(display-mode: standalone)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone === true;

    return ios && !standalone;
}

function keyToBytes(base64: string): Uint8Array<ArrayBuffer> {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4))
        .replace(/-/g, '+')
        .replace(/_/g, '/');
    const raw = atob(padded);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i);

    return bytes;
}

/** Kirim ke server dengan cookie sesi dan token XSRF (endpoint push membalas 204, bukan halaman Inertia). */
function send(
    method: 'POST' | 'DELETE',
    url: string,
    body: unknown,
): Promise<Response> {
    const xsrf = decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice(11) ?? '',
    );

    return fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrf,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });
}

/** Langganan push yang sudah ada di peramban ini, bila pernah diaktifkan. */
async function current(): Promise<PushSubscription | null | undefined> {
    return (
        await navigator.serviceWorker?.getRegistration('/')
    )?.pushManager?.getSubscription();
}

function save(sub: PushSubscription): Promise<Response> {
    const { endpoint, keys } = sub.toJSON();

    return send('POST', store.url(), {
        endpoint,
        keys,
        contentEncoding: 'aes128gcm',
    });
}

/** Setelah masuk: notifikasi HP ini disambungkan ke akun yang masuk. Kegagalan tidak mengganggu proses masuk. */
export async function resumePush(): Promise<void> {
    try {
        const sub = await current();
        if (sub) await save(sub);
    } catch {
        // notifikasi bisa diaktifkan lagi di halaman Profil
    }
}

/** Keluar akun: HP ini berhenti menerima notifikasi akun tersebut, lalu sesi ditutup. */
export async function signOut(): Promise<void> {
    try {
        const sub = await current();
        if (sub) {
            await send('DELETE', destroy.url(), { endpoint: sub.endpoint });
        }
    } catch {
        // tetap keluar walau pelepasan notifikasi gagal
    }
    router.post(logout.url());
}

/** Status dan tombol aktif/nonaktif notifikasi web push perangkat ini (FR-NOTIF-01). */
export function usePush() {
    const vapidKey = usePage().props.vapidPublicKey as string | null;
    const install = typeof window !== 'undefined' && needsHomeScreen();
    const supported =
        !install &&
        typeof window !== 'undefined' &&
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window &&
        !!vapidKey;
    const [state, setState] = useState<State>(
        install ? 'install' : supported ? 'busy' : 'unsupported',
    );

    useEffect(() => {
        if (!supported) return;
        if (Notification.permission === 'denied') {
            setState('denied');

            return;
        }
        void current()
            .then((sub) => setState(sub ? 'on' : 'off'))
            .catch(() => setState('off'));
    }, [supported]);

    const enable = useCallback(async () => {
        if (!supported || !vapidKey) return;
        setState('busy');
        try {
            if ((await Notification.requestPermission()) !== 'granted') {
                setState('denied');

                return;
            }
            const reg = await navigator.serviceWorker.register('/sw.js', {
                scope: '/',
            });
            await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: keyToBytes(vapidKey),
            });
            const res = await save(sub);
            setState(res.ok ? 'on' : 'off');
        } catch {
            setState('off');
        }
    }, [supported, vapidKey]);

    const disable = useCallback(async () => {
        setState('busy');
        const sub = await current();
        if (sub) {
            await send('DELETE', destroy.url(), { endpoint: sub.endpoint });
            await sub.unsubscribe();
        }
        setState('off');
    }, []);

    return { state, enable, disable };
}
