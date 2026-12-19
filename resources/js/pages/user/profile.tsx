import { Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Spinner } from '@/components/ui/spinner';
import { initials } from '@/components/user/identity-card';
import { StudentCard } from '@/components/user/student-card';
import { usePush } from '@/hooks/use-push';
import UserLayout from '@/layouts/user-layout';
import { dashboard, guide, logout } from '@/routes';
import { index as leaveRequests } from '@/routes/leave-requests';
import { password } from '@/routes/profil';
import type {
    IdentityCard as Card,
    StudentCard as StudentCardData,
} from '@/types/app';

const PUSH_TEXT = {
    unsupported: 'Tidak didukung di peramban ini',
    install: 'Di iPhone, pasang aplikasi ke layar utama dulu',
    denied: 'Diblokir; izinkan di pengaturan peramban',
    off: 'Nonaktif',
    on: 'Aktif di perangkat ini',
    busy: 'Memproses...',
};

/** Profil pengguna (PU-15). */
export default function Profile({
    card,
    studentCard,
}: {
    card: Card;
    studentCard: StudentCardData | null;
}) {
    const push = usePush();
    // Pindah peran (FR-NAV-06) bagi guru yang juga admin atau kepala sekolah.
    const isLeader = usePage().props.auth.roles.some((role) =>
        ['admin', 'kepala_sekolah', 'super_admin'].includes(role),
    );
    const idLabel = card.kind === 'siswa' ? 'NISN' : 'NIP';

    return (
        <UserLayout title="Profil" width="narrow">
            {studentCard ? (
                <StudentCard card={studentCard} />
            ) : (
                <section className="flex items-center gap-4 rounded-lg border border-border bg-card p-4 shadow-card">
                    <span
                        aria-hidden="true"
                        className="inline-flex size-14 shrink-0 items-center justify-center rounded-full bg-accent text-headline-md text-primary"
                    >
                        {initials(card.name)}
                    </span>
                    <div className="min-w-0">
                        <h2 className="truncate text-headline-sm">
                            {card.name}
                        </h2>
                        <p className="truncate text-sm font-medium text-muted-foreground">
                            {idLabel} {card.identifier}
                            {card.class && ` · ${card.class}`}
                        </p>
                    </div>
                </section>
            )}

            <nav
                aria-label="Pengaturan akun"
                className="overflow-hidden rounded-lg border border-border bg-card shadow-card"
            >
                <Row
                    href={leaveRequests.url()}
                    icon="description"
                    label="Pengajuan saya"
                />
                <Item
                    icon="notifications"
                    label="Aktifkan notifikasi"
                    detail={PUSH_TEXT[push.state]}
                    onClick={
                        push.state === 'on'
                            ? push.disable
                            : push.state === 'off'
                              ? push.enable
                              : push.state === 'install'
                                ? () => router.visit(guide.url())
                                : undefined
                    }
                    trailing={
                        push.state === 'busy' ? (
                            <Spinner />
                        ) : push.state === 'on' || push.state === 'off' ? (
                            <span
                                aria-hidden="true"
                                className={`inline-flex h-7 w-12 items-center rounded-full p-0.5 transition-colors ${push.state === 'on' ? 'bg-primary' : 'bg-border'}`}
                            >
                                <span
                                    className={`size-6 rounded-full bg-card shadow-card transition-transform ${push.state === 'on' ? 'translate-x-5' : ''}`}
                                />
                            </span>
                        ) : undefined
                    }
                    pressed={push.state === 'on'}
                />
                <Row
                    href={password.url()}
                    icon="lock"
                    label="Ganti kata sandi"
                />
                <Row href={guide.url()} icon="help" label="Panduan" />
                {isLeader && (
                    <Row
                        href={dashboard.url()}
                        icon="swap_horiz"
                        label="Pindah ke panel pimpinan"
                    />
                )}
                <Item
                    icon="power_settings_new"
                    label="Keluar akun"
                    danger
                    onClick={() => router.post(logout.url())}
                />
            </nav>
            <p className="text-center text-sm font-medium text-muted-foreground">
                Data diri salah? Hubungi admin sekolah.
            </p>
        </UserLayout>
    );
}

const ROW =
    'flex min-h-14 w-full items-center gap-3 border-b border-border px-4 py-2 text-left last:border-b-0 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset';

function Row({
    href,
    icon,
    label,
}: {
    href: string;
    icon: IconName;
    label: string;
}) {
    return (
        <Link href={href} className={`${ROW} hover:bg-accent`}>
            <Icon name={icon} className="text-primary" />
            <span className="flex-1 text-label-lg">{label}</span>
            <Icon name="chevron_right" className="text-muted-foreground" />
        </Link>
    );
}

function Item(props: {
    icon: IconName;
    label: string;
    detail?: string;
    danger?: boolean;
    pressed?: boolean;
    trailing?: ReactNode;
    onClick?: () => void;
}) {
    return (
        <button
            type="button"
            onClick={props.onClick}
            disabled={!props.onClick}
            aria-pressed={props.pressed}
            className={`${ROW} cursor-pointer disabled:cursor-not-allowed ${props.danger ? 'text-destructive hover:bg-status-pelanggaran' : 'hover:bg-accent'}`}
        >
            <Icon
                name={props.icon}
                className={props.danger ? '' : 'text-primary'}
            />
            <span className="min-w-0 flex-1">
                <span className="block text-label-lg">{props.label}</span>
                {props.detail && (
                    <span className="block text-sm font-medium text-muted-foreground">
                        {props.detail}
                    </span>
                )}
            </span>
            {props.trailing ??
                (!props.danger && (
                    <Icon
                        name="chevron_right"
                        className="text-muted-foreground"
                    />
                ))}
        </button>
    );
}
