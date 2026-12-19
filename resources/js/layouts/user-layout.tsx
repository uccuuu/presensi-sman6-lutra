import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { cn } from '@/lib/utils';
import { beranda, history, profil, schedule } from '@/routes';
import { index as attendance } from '@/routes/attendance';
import { index as notifications } from '@/routes/notifications';

type Props = {
    title: string;
    /** Tujuan tombol kembali; tanpa ini judul tampil tanpa tombol kembali. */
    back?: string;
    /** Ganti isi header (dipakai beranda untuk sapaan). */
    header?: ReactNode;
    children: ReactNode;
};

const NAV: { label: string; href: string; icon: IconName }[] = [
    { label: 'Beranda', href: beranda.url(), icon: 'home' },
    { label: 'Jadwal', href: schedule.url(), icon: 'calendar_month' },
    { label: 'Riwayat', href: history.url(), icon: 'history' },
    { label: 'Profil', href: profil.url(), icon: 'person' },
];

/** Kerangka aplikasi siswa, guru, dan pegawai: header, isi, dan navigasi bawah (PU-03). */
export default function UserLayout({ title, back, header, children }: Props) {
    return (
        <div className="min-h-svh bg-background text-foreground">
            <Head title={title} />
            <header className="sticky top-0 z-20 border-b border-border bg-card">
                <div className="mx-auto flex h-14 w-full max-w-[640px] items-center justify-between gap-3 px-4">
                    {header ?? (
                        <div className="flex min-w-0 items-center gap-1">
                            {back && (
                                <Link
                                    href={back}
                                    aria-label="Kembali"
                                    className="-ml-3 inline-flex size-12 shrink-0 items-center justify-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    <Icon name="arrow_back" />
                                </Link>
                            )}
                            <h1 className="truncate text-headline-sm">
                                {title}
                            </h1>
                        </div>
                    )}
                    <NotificationBell />
                </div>
            </header>

            <main className="mx-auto flex w-full max-w-[640px] flex-col gap-4 px-4 pt-4 pb-28">
                {children}
            </main>

            <BottomNav />
        </div>
    );
}

function NotificationBell() {
    const { unreadNotifications } = usePage().props;

    return (
        <Link
            href={notifications.url()}
            aria-label={
                unreadNotifications
                    ? `Notifikasi, ${unreadNotifications} belum dibaca`
                    : 'Notifikasi'
            }
            className="relative -mr-2 inline-flex size-12 shrink-0 items-center justify-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <Icon name="notifications" />
            {unreadNotifications > 0 && (
                <span className="absolute top-2.5 right-2.5 size-2.5 rounded-full border-2 border-card bg-destructive" />
            )}
        </Link>
    );
}

function BottomNav() {
    const { url } = usePage();
    const isActive = (href: string) =>
        url === href ||
        url.startsWith(href + '/') ||
        url.startsWith(href + '?');
    const item = (link: (typeof NAV)[number]) => (
        <Link
            key={link.href}
            href={link.href}
            aria-current={isActive(link.href) ? 'page' : undefined}
            className={cn(
                'flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                isActive(link.href)
                    ? 'text-primary'
                    : 'text-muted-foreground hover:text-foreground',
            )}
        >
            <Icon name={link.icon} />
            <span className="text-label-sm">{link.label}</span>
            <span
                aria-hidden="true"
                className={cn(
                    'size-1.5 rounded-full',
                    isActive(link.href) ? 'bg-yellow' : 'bg-transparent',
                )}
            />
        </Link>
    );

    return (
        <nav
            aria-label="Navigasi utama"
            className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-card pb-[env(safe-area-inset-bottom)]"
        >
            <div className="mx-auto grid h-16 w-full max-w-[640px] grid-cols-5 items-center px-1 text-center">
                {item(NAV[0])}
                {item(NAV[1])}
                <div className="flex justify-center">
                    <Link
                        href={attendance.url()}
                        aria-label="Absen"
                        aria-current={
                            isActive(attendance.url()) ? 'page' : undefined
                        }
                        className="-mt-4 inline-flex size-14 items-center justify-center rounded-full border-4 border-card bg-primary text-primary-foreground shadow-dialog transition-transform hover:bg-primary-hover focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                    >
                        <Icon name="fingerprint" />
                    </Link>
                </div>
                {item(NAV[2])}
                {item(NAV[3])}
            </div>
        </nav>
    );
}
