import { createInertiaApp } from '@inertiajs/react';
import { startTransition, StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { Toaster } from '@/components/ui/sonner';
import AuthLayout from '@/layouts/auth-layout';
import '@/lib/back'; // daftarkan pelacak tombol kembali sebelum halaman pertama dirender
import '@/lib/request-errors';

const appName = import.meta.env.VITE_APP_NAME || 'SIMANEM';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    // Halaman lain memasang UserLayout sendiri karena judul dan navigasinya berbeda-beda.
    layout: (name) => (name.startsWith('auth/') ? AuthLayout : null),
    setup({ el, App, props }) {
        if (!el) {
            return;
        }

        // Render pertama dicicil lewat transition, agar ponsel lambat tidak macet sesaat waktu aplikasi dibuka.
        void window.__css.then(() =>
            startTransition(() =>
                createRoot(el).render(
                    <StrictMode>
                        <App {...props} />
                        <Toaster />
                    </StrictMode>,
                ),
            ),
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
