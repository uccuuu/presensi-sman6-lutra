import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { SchoolIdentity } from '@/components/school-identity';
import { cn } from '@/lib/utils';
import { beranda, history, profil, schedule } from '@/routes';
import { index as announcements } from '@/routes/announcements';
import { index as attendance } from '@/routes/attendance';
import { index as leaveRequests } from '@/routes/leave-requests';
import { index as notifications } from '@/routes/notifications';

type Props = {
    title: string;
    /** Tujuan tombol kembali; tanpa ini judul tampil tanpa tombol kembali. */
    back?: string;
    /** Ganti isi header (dipakai beranda untuk sapaan). */
    header?: ReactNode;
    /** Lebar isi di layar besar: 'wide' untuk halaman berkolom, 'narrow' untuk formulir dan alur kamera. */
    width?: 'wide' | 'narrow';
    children: ReactNode;
};

type NavItem = { label: string; href: string; icon: IconName };

const BOTTOM_NAV: NavItem[] = [
    { label: 'Beranda', href: beranda.url(), icon: 'home' },
    { label: 'Jadwal', href: schedule.url(), icon: 'calendar_month' },
    { label: 'Riwayat', href: history.url(), icon: 'history' },
    { label: 'Profil', href: profil.url(), icon: 'person' },
];

const SIDE_NAV: NavItem[] = [
    { label: 'Beranda', href: beranda.url(), icon: 'home' },
    { label: 'Jadwal', href: schedule.url(), icon: 'calendar_month' },
    { label: 'Riwayat', href: history.url(), icon: 'history' },
    { label: 'Pengajuan', href: leaveRequests.url(), icon: 'description' },
    { label: 'Pengumuman', href: announcements.url(), icon: 'campaign' },
    { label: 'Profil', href: profil.url(), icon: 'person' },
];

function useIsActive() {
    const { url } = usePage();

    return (href: string) =>
        url === href ||
        url.startsWith(href + '/') ||
        url.startsWith(href + '?');
}

/**
 * Kerangka aplikasi siswa, guru, dan pegawai (PU-03).
 * Ponsel: header dan navigasi bawah. Tablet dan laptop (md ke atas): navigasi samping dan isi lebih lebar.
 */
export default function UserLayout({
    title,
    back,
    header,
    width = 'wide',
    children,
}: Props) {
    return (
        <div className="min-h-svh bg-background text-foreground md:flex">
            <Head title={title} />
            <SideNav />

            <div className="min-w-0 flex-1">
                <header className="sticky top-0 z-20 border-b border-border bg-card">
                    <div
                        className={cn(
                            'mx-auto flex h-14 w-full items-center justify-between gap-3 px-4 md:h-16 md:px-6',
                            width === 'wide' ? 'max-w-5xl' : 'max-w-2xl',
                        )}
                    >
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
                                <h1 className="truncate text-headline-sm md:text-headline-md">
                                    {title}
                                </h1>
                            </div>
                        )}
                        <NotificationBell />
                    </div>
                </header>

                <main
                    className={cn(
                        'mx-auto flex w-full flex-col gap-4 px-4 pt-4 pb-28 md:px-6 md:pt-6 md:pb-10',
                        width === 'wide' ? 'max-w-5xl' : 'max-w-2xl',
                    )}
                >
                    {children}
                </main>
            </div>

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

function SideNav() {
    const isActive = useIsActive();

    return (
        <aside className="sticky top-0 hidden h-svh shrink-0 flex-col gap-6 overflow-y-auto border-r border-border bg-card p-4 md:flex md:w-56 lg:w-64">
            <div className="[&>div]:justify-start">
                <SchoolIdentity />
            </div>
            <Link
                href={attendance.url()}
                aria-current={isActive(attendance.url()) ? 'page' : undefined}
                className="inline-flex h-13 items-center justify-center gap-2 rounded-md bg-primary text-label-lg text-primary-foreground hover:bg-primary-hover focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
            >
                <Icon name="fingerprint" />
                Absen
            </Link>
            <nav aria-label="Navigasi utama" className="flex flex-col gap-1">
                {SIDE_NAV.map((link) => (
                    <Link
                        key={link.href}
                        href={link.href}
                        aria-current={isActive(link.href) ? 'page' : undefined}
                        className={cn(
                            'flex min-h-12 items-center gap-3 rounded-md px-3 text-label-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            isActive(link.href)
                                ? 'bg-accent text-primary'
                                : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                        )}
                    >
                        <Icon name={link.icon} />
                        {link.label}
                        {isActive(link.href) && (
                            <span
                                aria-hidden="true"
                                className="ml-auto size-1.5 rounded-full bg-yellow"
                            />
                        )}
                    </Link>
                ))}
            </nav>
        </aside>
    );
}

function BottomNav() {
    const isActive = useIsActive();
    const item = (link: NavItem) => (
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
            className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-card pb-[env(safe-area-inset-bottom)] md:hidden"
        >
            <div className="mx-auto grid h-16 w-full max-w-[640px] grid-cols-5 items-center px-1 text-center">
                {item(BOTTOM_NAV[0])}
                {item(BOTTOM_NAV[1])}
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
                {item(BOTTOM_NAV[2])}
                {item(BOTTOM_NAV[3])}
            </div>
        </nav>
    );
}
