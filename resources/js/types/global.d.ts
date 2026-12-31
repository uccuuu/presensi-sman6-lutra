import type { Auth } from '@/types/auth';

declare global {
    interface Window {
        /** Selesai setelah CSS aplikasi terpasang (app.blade.php). */
        __css: Promise<unknown>;
    }
}

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            unreadNotifications: number;
            school: { name: string; place: string };
            qrAttendance: boolean;
            [key: string]: unknown;
        };
    }
}
