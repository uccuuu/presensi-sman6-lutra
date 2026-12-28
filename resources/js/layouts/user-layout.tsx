import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { PageSkeleton } from '@/components/page-skeleton';
import { SchoolIdentity } from '@/components/school-identity';
import { SchoolLogo } from '@/components/school-logo';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    ATTENDING_ROLES,
    panelBarMenu,
    panelMenu,
    panelRoleLabel,
} from '@/layouts/panel-nav';
import type { NavItem } from '@/layouts/panel-nav';
import { useFreshOnReturn, usePageLoading } from '@/hooks/use-page-loading';
import { backHref, canGoBack } from '@/lib/back';
import { cn } from '@/lib/utils';
import {
    beranda,
    dashboard,
    guide,
    history,
    homeroom,
    logout,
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
import { edit as accountSettings } from '@/routes/profile';

type Props = {
    title: string;
    /** Tujuan tombol kembali; tanpa ini judul tampil tanpa tombol kembali. */
    back?: string;
    /** Ganti isi header (dipakai beranda untuk sapaan). */
    header?: ReactNode;
    /** Lebar isi di layar besar: 'wide' untuk halaman berkolom, 'narrow' untuk formulir dan alur kamera. */
    width?: 'wide' | 'narrow';
    /** Panel manajemen (PA-*): menu sesuai peran pimpinan, tanpa tombol Absen. */
    panel?: boolean;
    children: ReactNode;
};

// Peran yang punya panel; pembina yang juga guru pindah ke Kegiatan saya.
const LEADER_ROLES = ['admin', 'kepala_sekolah', 'super_admin', 'pembina'];

/** Menu sesuai peran (PU-03): siswa dan pegawai melihat Riwayat, guru Jurnal, wali kelas Kelas. */
function useNav() {
    const { roles, prays } = usePage().props.auth;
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
        ...(prays
            ? ([
                  { label: 'Sholat', href: prayers.url(), icon: 'mosque' },
              ] as NavItem[])
            : []),
        ...(isStudent
            ? ([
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

// Panel admin berisi tabel lebar: memakai lebar layar sampai 1600 px agar tidak sempit di monitor lebar.
const PANEL_WIDTH = 'max-w-[100rem]';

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
    const page = usePage();
    // Menu yang diketuk langsung ditandai, tidak menunggu halamannya selesai dimuat.
    const url = usePageLoading() ?? page.url;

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
    panel = false,
    children,
}: Props) {
    const { url } = usePage();
    const scrolled = useScrolled();
    const target = usePageLoading();
    const reloading = target === url.split('?')[0]; // saringan atau halaman tabel: isi lama tetap terbaca
    const leaving = target !== null && !reloading;
    useFreshOnReturn();

    return (
        <div className="min-h-svh bg-background text-foreground min-[600px]:flex">
            <Head title={title} />
            {panel ? <PanelSideNav /> : <SideNav />}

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
                            panel
                                ? PANEL_WIDTH
                                : width === 'wide'
                                  ? 'max-w-5xl 2xl:max-w-6xl'
                                  : 'max-w-2xl',
                        )}
                    >
                        {leaving ? (
                            <span className="h-6 w-40 animate-pulse rounded-sm bg-border" />
                        ) : (
                            (header ?? (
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
                            ))
                        )}
                        <NotificationBell />
                    </div>
                </header>

                <main
                    className={cn(
                        // DESIGN.md 6.2 dan 6.5: margin 16/24/32 px (kiri = kanan), ruang bawah 96 px + area aman di atas navigasi bawah.
                        // Atas 4/8 px: header menyatu dengan latar, jadi teks judul ke kartu pertama sekitar 22-28 px.
                        'mx-auto flex w-full flex-col gap-4 pt-1 pr-[calc(1rem+env(safe-area-inset-right))] pb-[calc(6rem+env(safe-area-inset-bottom))] pl-[calc(1rem+env(safe-area-inset-left))] min-[600px]:pt-2 min-[600px]:pr-[calc(1.5rem+env(safe-area-inset-right))] min-[600px]:pb-[calc(2.5rem+env(safe-area-inset-bottom))] min-[600px]:pl-6 min-[840px]:pr-[calc(2rem+env(safe-area-inset-right))] min-[840px]:pl-8',
                        panel
                            ? PANEL_WIDTH
                            : width === 'wide'
                              ? 'max-w-5xl 2xl:max-w-6xl'
                              : 'max-w-2xl',
                    )}
                >
                    {leaving && <PageSkeleton path={target} />}
                    {/* Halaman asal disembunyikan, bukan dilepas: isian formulir tetap ada bila halaman tujuan gagal dimuat. */}
                    <div
                        hidden={leaving}
                        aria-busy={reloading}
                        className={cn(
                            !leaving && 'contents',
                            reloading &&
                                '[&>*]:pointer-events-none [&>*]:opacity-60 [&>*]:transition-opacity',
                        )}
                    >
                        {children}
                    </div>
                </main>
            </div>

            {panel ? <PanelBottomNav /> : <BottomNav />}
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
                            'flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-md px-1 text-label-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none min-[840px]:min-h-12 min-[840px]:flex-row min-[840px]:justify-start min-[840px]:gap-3 min-[840px]:px-3 min-[840px]:py-2 min-[840px]:text-label-md',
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

/** Menu samping panel: rel ikon di tablet, menu lengkap di laptop (Stitch PA-08, PA-03). */
function PanelSideNav() {
    const isActive = useIsActive();
    const roles = usePage().props.auth.roles;
    const menu = panelMenu(roles);

    return (
        <aside className="sticky top-0 hidden h-svh w-[calc(7rem+env(safe-area-inset-left))] shrink-0 flex-col gap-4 overflow-y-auto border-r border-border bg-card pt-[calc(1rem+env(safe-area-inset-top))] pr-2 pb-[calc(1rem+env(safe-area-inset-bottom))] pl-[calc(0.5rem+env(safe-area-inset-left))] min-[600px]:flex min-[840px]:w-[calc(16rem+env(safe-area-inset-left))] min-[840px]:pr-4 min-[840px]:pl-[calc(1rem+env(safe-area-inset-left))] min-[1280px]:w-[calc(18rem+env(safe-area-inset-left))]">
            <div className="flex items-center justify-center gap-3 min-[840px]:justify-start min-[840px]:px-1">
                <SchoolLogo className="h-11 w-auto shrink-0" />
                <div className="hidden min-w-0 min-[840px]:block">
                    <p className="truncate text-label-md">SMAN 6 Luwu Utara</p>
                    <p className="truncate text-sm font-medium text-muted-foreground">
                        {panelRoleLabel(roles)}
                    </p>
                </div>
            </div>
            <nav aria-label="Menu panel" className="flex w-full flex-col gap-1">
                {menu.map((link) => (
                    <PanelLink
                        key={link.href}
                        link={link}
                        active={isActive(link.href)}
                    />
                ))}
            </nav>
            <div className="mt-auto flex w-full flex-col gap-1 border-t border-border pt-3">
                <PanelFooterLinks />
            </div>
        </aside>
    );
}

function PanelLink({ link, active }: { link: NavItem; active: boolean }) {
    return (
        <Link
            href={link.href}
            aria-current={active ? 'page' : undefined}
            className={cn(
                'flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-md px-1 text-label-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none min-[840px]:min-h-12 min-[840px]:flex-row min-[840px]:justify-start min-[840px]:gap-3 min-[840px]:px-3 min-[840px]:text-label-lg',
                active
                    ? 'bg-accent text-primary'
                    : 'text-muted-foreground hover:bg-accent hover:text-foreground',
            )}
        >
            <Icon name={link.icon} />
            <span className="max-w-full truncate min-[840px]:hidden">
                {link.short ?? link.label}
            </span>
            {/* Label panjang (Data guru dan pegawai) turun ke baris kedua, tidak terpotong. */}
            <span className="hidden min-w-0 leading-snug min-[840px]:line-clamp-2">
                {link.label}
            </span>
            {active && (
                <span
                    aria-hidden="true"
                    className="ml-auto hidden size-1.5 rounded-full bg-yellow min-[840px]:block"
                />
            )}
        </Link>
    );
}

/** Akun saya, pindah ke aplikasi (bila pengguna juga ikut absen), dan keluar. */
function PanelFooterLinks({ wide = false }: { wide?: boolean }) {
    const roles = usePage().props.auth.roles;
    const attends = roles.some((role) => ATTENDING_ROLES.includes(role));
    const row = cn(
        'flex min-h-12 w-full items-center rounded-md text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
        wide
            ? 'gap-3 px-3'
            : 'flex-col justify-center gap-0.5 px-1 text-label-sm min-[840px]:flex-row min-[840px]:justify-start min-[840px]:gap-3 min-[840px]:px-3 min-[840px]:text-label-md',
    );

    return (
        <>
            <Link
                href={accountSettings.url()}
                className={cn(
                    row,
                    'text-muted-foreground hover:bg-accent hover:text-foreground',
                )}
            >
                <Icon name="person" />
                <span className="max-w-full truncate">Akun saya</span>
            </Link>
            {attends && (
                <Link
                    href={beranda.url()}
                    className={cn(row, 'text-primary hover:bg-accent')}
                >
                    <Icon name="swap_horiz" />
                    <span className="max-w-full truncate">
                        Pindah ke aplikasi
                    </span>
                </Link>
            )}
            <button
                type="button"
                onClick={() => router.post(logout.url())}
                className={cn(
                    row,
                    'cursor-pointer text-destructive hover:bg-status-pelanggaran',
                )}
            >
                <Icon name="power_settings_new" />
                <span className="max-w-full truncate">Keluar akun</span>
            </button>
        </>
    );
}

/** Ponsel: empat menu utama sesuai peran dan tombol Menu yang membuka daftar lengkap. */
function PanelBottomNav() {
    const isActive = useIsActive();
    const roles = usePage().props.auth.roles;
    const menu = panelMenu(roles);
    const [open, setOpen] = useState(false);
    const { url } = usePage();

    // Tutup daftar menu saat halaman berganti.
    useEffect(() => setOpen(false), [url]);

    const shown = panelBarMenu(roles);
    const cols = [
        'grid-cols-1',
        'grid-cols-2',
        'grid-cols-3',
        'grid-cols-4',
        'grid-cols-5',
    ][shown.length];

    return (
        <nav
            aria-label="Menu panel"
            className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-card pr-[env(safe-area-inset-right)] pb-[env(safe-area-inset-bottom)] pl-[env(safe-area-inset-left)] min-[600px]:hidden"
        >
            <div
                className={cn(
                    'mx-auto grid h-16 w-full max-w-[640px] items-center px-1 text-center',
                    cols,
                )}
            >
                {shown.map((link) => (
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
                        <span className="max-w-full truncate px-0.5 text-label-sm">
                            {link.short ?? link.label}
                        </span>
                        <span
                            aria-hidden="true"
                            className={cn(
                                'size-1.5 rounded-full',
                                isActive(link.href)
                                    ? 'bg-yellow'
                                    : 'bg-transparent',
                            )}
                        />
                    </Link>
                ))}
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    aria-haspopup="dialog"
                    className="flex min-h-12 cursor-pointer flex-col items-center justify-center gap-0.5 rounded-md text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <Icon name="menu" />
                    <span className="text-label-sm">Menu</span>
                    <span aria-hidden="true" className="size-1.5" />
                </button>
            </div>
            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent className="w-[min(20rem,85vw)] overflow-y-auto bg-card p-4">
                    <div className="mb-4 flex items-center gap-3 pr-10">
                        <SchoolLogo className="h-11 w-auto shrink-0" />
                        <div className="min-w-0">
                            <SheetTitle className="truncate text-label-lg">
                                SMAN 6 Luwu Utara
                            </SheetTitle>
                            <SheetDescription className="truncate text-sm font-medium">
                                {panelRoleLabel(roles)}
                            </SheetDescription>
                        </div>
                    </div>
                    <nav
                        aria-label="Semua menu panel"
                        className="flex flex-col gap-1"
                    >
                        {menu.map((link) => (
                            <Link
                                key={link.href}
                                href={link.href}
                                aria-current={
                                    isActive(link.href) ? 'page' : undefined
                                }
                                className={cn(
                                    'flex min-h-12 items-center gap-3 rounded-md px-3 text-label-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    isActive(link.href)
                                        ? 'bg-accent text-primary'
                                        : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                                )}
                            >
                                <Icon name={link.icon} />
                                {link.label}
                            </Link>
                        ))}
                    </nav>
                    <div className="mt-4 flex flex-col gap-1 border-t border-border pt-3">
                        <PanelFooterLinks wide />
                    </div>
                </SheetContent>
            </Sheet>
        </nav>
    );
}
