import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import AuthLayout from '@/layouts/auth-layout';
import '@/lib/back'; // daftarkan pelacak tombol kembali sebelum halaman pertama dirender
import '@/lib/request-errors';

const appName = import.meta.env.VITE_APP_NAME || 'Presensi SMAN 6 Luwu Utara';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    // Halaman lain memasang UserLayout sendiri karena judul dan navigasinya berbeda-beda.
    layout: (name) => (name.startsWith('auth/') ? AuthLayout : null),
    strictMode: true,
    withApp(app) {
        return (
            <>
                {app}
                <Toaster />
            </>
        );
    },
    progress: {
        color: '#1558D4',
    },
});

if ('serviceWorker' in navigator && import.meta.env.PROD) {
    window.addEventListener('load', () => {
        void navigator.serviceWorker
            .register('/sw.js', { scope: '/' })
            .catch(() => {});
    });
}
