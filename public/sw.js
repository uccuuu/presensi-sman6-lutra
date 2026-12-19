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
