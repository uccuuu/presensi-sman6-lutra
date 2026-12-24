const PRECACHE_MANIFEST = self.__WB_MANIFEST;

const STATIC_CACHE_PREFIX = 'presensi-static-';

function computeCacheVersion(entries) {
    const raw = JSON.stringify(entries);
    let hash = 2166136261;

    for (let i = 0; i < raw.length; i += 1) {
        hash ^= raw.charCodeAt(i);
        hash = Math.imul(hash, 16777619);
    }

    return (hash >>> 0).toString(16).padStart(8, '0');
}

const STATIC_CACHE_NAME = `${STATIC_CACHE_PREFIX}${computeCacheVersion(PRECACHE_MANIFEST)}`;

function isAllowlistedStaticPath(pathname) {
    return (
        pathname.startsWith('/build/assets/') ||
        pathname.startsWith('/icons/') ||
        pathname.startsWith('/images/') ||
        pathname === '/apple-touch-icon.png' ||
        pathname === '/favicon.ico'
    );
}

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE_NAME).then((cache) =>
            Promise.all(
                PRECACHE_MANIFEST.map(async (entry) => {
                    const rawUrl =
                        typeof entry === 'string' ? entry : entry.url;
                    const revision =
                        typeof entry === 'string' ? null : entry.revision;

                    if (typeof rawUrl !== 'string' || !rawUrl.startsWith('/')) {
                        return;
                    }

                    const request = revision
                        ? new Request(rawUrl, { cache: 'reload' })
                        : rawUrl;
                    const response = await fetch(request);

                    if (response.ok) {
                        await cache.put(rawUrl, response);
                    }
                }),
            ),
        ),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter(
                            (key) =>
                                key.startsWith(STATIC_CACHE_PREFIX) &&
                                key !== STATIC_CACHE_NAME,
                        )
                        .map((key) => caches.delete(key)),
                ),
            ),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.headers.has('X-Inertia')) {
        return;
    }

    const accept = request.headers.get('Accept') || '';

    if (accept.includes('application/json')) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match('/offline.html')),
        );
        return;
    }

    if (!isAllowlistedStaticPath(url.pathname)) {
        return;
    }

    const cacheKey = url.pathname + url.search;

    event.respondWith(
        caches.open(STATIC_CACHE_NAME).then(async (cache) => {
            const cached = await cache.match(cacheKey);

            if (cached) {
                return cached;
            }

            const response = await fetch(request);

            if (
                response.ok &&
                response.type === 'basic' &&
                !response.redirected
            ) {
                await cache.put(cacheKey, response.clone());
            }

            return response;
        }),
    );
});

// Service worker web push (FR-NOTIF-01). Hanya menampilkan notifikasi dan membuka halaman di situs ini.
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = {
            title: 'Presensi SMAN 6 Luwu Utara',
            body: event.data ? event.data.text() : '',
        };
    }

    event.waitUntil(
        self.registration.showNotification(
            data.title || 'Presensi SMAN 6 Luwu Utara',
            {
                body: data.body || '',
                icon: data.icon || '/apple-touch-icon.png',
                badge: '/apple-touch-icon.png',
                data: data.data || {},
            },
        ),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    // Hanya alamat relatif di situs ini; tautan luar diabaikan.
    const target =
        typeof event.notification.data?.url === 'string' &&
        event.notification.data.url.startsWith('/') &&
        !event.notification.data.url.startsWith('//')
            ? event.notification.data.url
            : '/';

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((windows) => {
                const open = windows.find(
                    (w) => new URL(w.url).origin === self.location.origin,
                );
                return open
                    ? open.navigate(target).then((w) => w && w.focus())
                    : self.clients.openWindow(target);
            }),
    );
});
