import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { SchoolIdentity } from '@/components/school-identity';
import { backHref, canGoBack } from '@/lib/back';
import { cn } from '@/lib/utils';
import {
    beranda,
    dashboard,
    guide,
    history,
    homeroom,
    profil,
    schedule,
} from '@/routes';
import { index as activities } from '@/routes/activities';
import { index as announcements } from '@/routes/announcements';
import { index as attendance } from '@/routes/attendance';
import { index as journals } from '@/routes/journals';
import { index as leaveRequests } from '@/routes/leave-requests';
import { index as notifications } from '@/routes/notifications';
import { index as prayers } from '@/routes/prayers';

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

const LEADER_ROLES = ['admin', 'kepala_sekolah', 'super_admin'];

/** Menu sesuai peran (PU-03): siswa dan pegawai melihat Riwayat, guru Jurnal, wali kelas Kelas. */
function useNav() {
    const roles = usePage().props.auth.roles;
    const isStudent = roles.includes('siswa');
    const isTeacher = roles.includes('guru');
    const isHomeroom = roles.includes('wali_kelas');
    const fourth: NavItem = isHomeroom
        ? { label: 'Kelas', href: homeroom.url(), icon: 'school' }
        : isTeacher
          ? { label: 'Jurnal', href: journals.url(), icon: 'menu_book' }
          : { label: 'Riwayat', href: history.url(), icon: 'history' };

    const bottom: NavItem[] = [
        { label: 'Beranda', href: beranda.url(), icon: 'home' },
        { label: 'Jadwal', href: schedule.url(), icon: 'calendar_month' },
        fourth,
        { label: 'Profil', href: profil.url(), icon: 'person' },
    ];

    const side: NavItem[] = [
        { label: 'Beranda', href: beranda.url(), icon: 'home' },
        { label: 'Jadwal', href: schedule.url(), icon: 'calendar_month' },
        { label: 'Riwayat', href: history.url(), icon: 'history' },
        ...(isStudent
            ? ([
                  { label: 'Sholat', href: prayers.url(), icon: 'mosque' },
                  { label: 'Kegiatan', href: activities.url(), icon: 'groups' },
              ] as NavItem[])
            : []),
        ...(isTeacher
            ? ([
                  { label: 'Jurnal', href: journals.url(), icon: 'menu_book' },
              ] as NavItem[])
            : []),
        ...(isHomeroom
            ? ([
                  { label: 'Kelas', href: homeroom.url(), icon: 'school' },
              ] as NavItem[])
            : []),
        { label: 'Pengajuan', href: leaveRequests.url(), icon: 'description' },
        { label: 'Pengumuman', href: announcements.url(), icon: 'campaign' },
        { label: 'Panduan', href: guide.url(), icon: 'help' },
        { label: 'Profil', href: profil.url(), icon: 'person' },
    ];

    return {
        bottom,
        side,
        isLeader: roles.some((role) => LEADER_ROLES.includes(role)),
    };
}

function useScrolled() {
    const [scrolled, setScrolled] = useState(false);

    useEffect(() => {
        const update = () => setScrolled(window.scrollY > 4);
        update();
        window.addEventListener('scroll', update, { passive: true });

        return () => window.removeEventListener('scroll', update);
    }, []);

    return scrolled;
}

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
    const { url } = usePage();
    const scrolled = useScrolled();

    return (
        <div className="min-h-svh bg-background text-foreground min-[600px]:flex">
            <Head title={title} />
            <SideNav />

            <div className="min-w-0 flex-1">
                {/* Saat diam header menyatu dengan latar halaman (judul dan kartu pertama satu kelompok);
                    setelah digulir menjadi putih bergaris agar konten tidak tembus di belakangnya. */}
                <header
                    className={cn(
                        'sticky top-0 z-20 border-b pt-[env(safe-area-inset-top)] transition-colors duration-150',
                        scrolled
                            ? 'border-border bg-card'
                            : 'border-transparent bg-background',
                    )}
                >
                    <div
                        className={cn(
                            'mx-auto flex w-full items-center justify-between gap-3 pr-[calc(1rem+env(safe-area-inset-right))] pl-[calc(1rem+env(safe-area-inset-left))] min-[600px]:pr-[calc(1.5rem+env(safe-area-inset-right))] min-[600px]:pl-6 min-[840px]:pr-[calc(2rem+env(safe-area-inset-right))] min-[840px]:pl-8',
                            // Sapaan Beranda (avatar + dua baris setinggi 40 px): jarak ke tepi atas 14 px di HP,
                            // 18 px di tablet, 20 px di laptop; jarak bawah tetap 12 px. Halaman lain tetap 56/64 px.
                            header
                                ? 'h-[66px] pt-[2px] min-[600px]:h-[70px] min-[600px]:pt-[6px] min-[840px]:h-[72px] min-[840px]:pt-[8px]'
                                : 'h-14 min-[600px]:h-16',
                            width === 'wide'
                                ? 'max-w-5xl 2xl:max-w-6xl'
                                : 'max-w-2xl',
                        )}
                    >
                        {header ?? (
                            <div className="flex min-w-0 items-center gap-1">
                                {back && (
                                    <Link
                                        href={backHref(url, back)}
                                        onClick={(event) => {
                                            // Kembali ke halaman asal (mis. Jadwal -> Notifikasi -> Jadwal), bukan selalu ke alamat cadangan.
                                            if (canGoBack()) {
                                                event.preventDefault();
                                                window.history.back();
                                            }
                                        }}
                                        aria-label="Kembali"
                                        className="-ml-3 inline-flex size-12 shrink-0 items-center justify-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <Icon name="arrow_back" />
                                    </Link>
                                )}
                                <h1 className="truncate text-headline-sm min-[600px]:text-headline-md">
                                    {title}
                                </h1>
                            </div>
                        )}
                        <NotificationBell />
                    </div>
                </header>

                <main
                    className={cn(
                        // DESIGN.md 6.2 dan 6.5: margin 16/24/32 px (kiri = kanan), ruang bawah 96 px + area aman di atas navigasi bawah.
                        // Atas 4/8 px: header menyatu dengan latar, jadi teks judul ke kartu pertama sekitar 22-28 px.
                        'mx-auto flex w-full flex-col gap-4 pt-1 pr-[calc(1rem+env(safe-area-inset-right))] pb-[calc(6rem+env(safe-area-inset-bottom))] pl-[calc(1rem+env(safe-area-inset-left))] min-[600px]:pt-2 min-[600px]:pr-[calc(1.5rem+env(safe-area-inset-right))] min-[600px]:pb-[calc(2.5rem+env(safe-area-inset-bottom))] min-[600px]:pl-6 min-[840px]:pr-[calc(2rem+env(safe-area-inset-right))] min-[840px]:pl-8',
                        width === 'wide'
                            ? 'max-w-5xl 2xl:max-w-6xl'
                            : 'max-w-2xl',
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

/** Tablet (md): rel ikon sempit seperti Stitch PU-03 768 px. Laptop (lg): menu samping lengkap seperti PU-03 1280 px. */
function SideNav() {
    const isActive = useIsActive();
    const { side, isLeader } = useNav();

    return (
        <aside className="sticky top-0 hidden h-svh w-[calc(7rem+env(safe-area-inset-left))] shrink-0 flex-col items-center gap-4 overflow-y-auto border-r border-border bg-card pt-[calc(1rem+env(safe-area-inset-top))] pr-2 pb-[calc(1rem+env(safe-area-inset-bottom))] pl-[calc(0.5rem+env(safe-area-inset-left))] min-[600px]:flex min-[840px]:w-[calc(16rem+env(safe-area-inset-left))] min-[840px]:items-stretch min-[840px]:pr-4 min-[840px]:pl-[calc(1rem+env(safe-area-inset-left))]">
            <div className="hidden min-[840px]:block [&>div]:justify-start">
                <SchoolIdentity />
            </div>
            <Link
                href={attendance.url()}
                aria-label="Absen"
                aria-current={isActive(attendance.url()) ? 'page' : undefined}
                className="inline-flex size-14 shrink-0 items-center justify-center gap-2 rounded-full bg-primary text-label-lg text-primary-foreground hover:bg-primary-hover focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98] min-[840px]:h-13 min-[840px]:w-full min-[840px]:rounded-md"
            >
                <Icon name="fingerprint" />
                <span className="hidden min-[840px]:inline">Absen</span>
            </Link>
            <nav
                aria-label="Navigasi utama"
                className="flex w-full flex-col gap-1"
            >
                {side.map((link) => (
                    <Link
                        key={link.href}
                        href={link.href}
                        aria-current={isActive(link.href) ? 'page' : undefined}
                        className={cn(
                            'flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-md px-1 text-label-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none min-[840px]:min-h-12 min-[840px]:flex-row min-[840px]:justify-start min-[840px]:gap-3 min-[840px]:px-3 min-[840px]:text-label-lg',
                            isActive(link.href)
                                ? 'bg-accent text-primary'
                                : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                        )}
                    >
                        <Icon name={link.icon} />
                        <span className="max-w-full truncate">
                            {link.label}
                        </span>
                        {isActive(link.href) && (
                            <span
                                aria-hidden="true"
                                className="ml-auto hidden size-1.5 rounded-full bg-yellow min-[840px]:block"
                            />
                        )}
                    </Link>
                ))}
            </nav>
            {isLeader && (
                <Link
                    href={dashboard.url()}
                    className="mt-auto flex min-h-14 w-full flex-col items-center justify-center gap-0.5 rounded-md border border-border px-1 text-label-sm text-primary hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none min-[840px]:min-h-12 min-[840px]:flex-row min-[840px]:gap-3 min-[840px]:px-3 min-[840px]:text-label-md"
                >
                    <Icon name="swap_horiz" />
                    <span className="max-w-full truncate">Pindah ke panel</span>
                </Link>
            )}
        </aside>
    );
}

function BottomNav() {
    const isActive = useIsActive();
    const { bottom } = useNav();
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
            className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-card pr-[env(safe-area-inset-right)] pb-[env(safe-area-inset-bottom)] pl-[env(safe-area-inset-left)] min-[600px]:hidden"
        >
            <div className="mx-auto grid h-16 w-full max-w-[640px] grid-cols-5 items-center px-1 text-center">
                {item(bottom[0])}
                {item(bottom[1])}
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
                {item(bottom[2])}
                {item(bottom[3])}
            </div>
        </nav>
    );
}
