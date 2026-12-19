import { Link, router } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { IdentityCard } from '@/components/user/identity-card';
import UserLayout from '@/layouts/user-layout';
import { logout } from '@/routes';
import { edit as security } from '@/routes/security';
import { index as leaveRequests } from '@/routes/leave-requests';
import type { IdentityCard as Card } from '@/types/app';

/** Profil pengguna: identitas, keamanan akun, dan keluar. */
export default function Profile({ card }: { card: Card }) {
    return (
        <UserLayout title="Profil">
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start">
                <IdentityCard card={card} />
                <div className="flex flex-col gap-4">
                    <nav
                        aria-label="Pengaturan akun"
                        className="overflow-hidden rounded-lg border border-border bg-card shadow-card"
                    >
                        <Row
                            href={security.url()}
                            icon="lock"
                            label="Kata sandi dan keamanan"
                        />
                        <Row
                            href={leaveRequests.url()}
                            icon="description"
                            label="Pengajuan saya"
                        />
                        <button
                            type="button"
                            onClick={() => router.post(logout.url())}
                            className="flex min-h-14 w-full cursor-pointer items-center gap-3 px-4 text-left text-destructive hover:bg-status-pelanggaran focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                        >
                            <Icon name="power_settings_new" />
                            <span className="text-label-lg">Keluar</span>
                        </button>
                    </nav>
                    <p className="text-center text-sm font-medium text-muted-foreground">
                        Data diri salah? Hubungi admin sekolah.
                    </p>
                </div>
            </div>
        </UserLayout>
    );
}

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
        <Link
            href={href}
            className="flex min-h-14 items-center gap-3 border-b border-border px-4 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
        >
            <Icon name={icon} className="text-primary" />
            <span className="flex-1 text-label-lg">{label}</span>
            <Icon name="chevron_right" className="text-muted-foreground" />
        </Link>
    );
}
