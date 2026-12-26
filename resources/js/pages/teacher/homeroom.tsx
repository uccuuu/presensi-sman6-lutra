import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Chip, longDate, Panel, Character } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { attendance as classAttendance } from '@/routes/classes';
import {
    announcement,
    approvals,
    correction,
    promotion as homeroomPromotion,
    recap,
    selfies,
} from '@/routes/homeroom';

type Props = {
    class: { id: number; name: string; students: number };
    date: string;
    summary: {
        hadir: number;
        terlambat: number;
        keterangan: number;
        alpa: number;
        tidak_sholat: number;
    };
    pending: number;
    promotion: { submitted: boolean } | null;
};

/** Hub wali kelas: ringkasan hari ini dan pintu ke pengelolaan kelas. */
export default function Homeroom({
    class: schoolClass,
    date,
    summary,
    pending,
    promotion,
}: Props) {
    const stats: [string, number, IconName, string][] = [
        ['Hadir', summary.hadir, 'check_circle', 'text-on-status-hadir'],
        [
            'Terlambat',
            summary.terlambat,
            'schedule',
            'text-on-status-perhatian',
        ],
        [
            'Keterangan',
            summary.keterangan,
            'description',
            'text-on-status-keterangan',
        ],
        ['Alpa', summary.alpa, 'cancel', 'text-on-status-pelanggaran'],
        [
            'Tidak sholat',
            summary.tidak_sholat,
            'mosque',
            'text-on-status-pelanggaran',
        ],
    ];

    return (
        <UserLayout title={`Kelas ${schoolClass.name}`}>
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start">
                <Panel
                    title="Ringkasan hari ini"
                    action={
                        <span className="text-sm font-medium text-muted-foreground">
                            {longDate(date)}
                        </span>
                    }
                >
                    <div className="flex items-start gap-3">
                        <dl className="grid flex-1 grid-cols-2 gap-x-4 gap-y-2">
                            {stats.map(([label, value, icon, color]) => (
                                <div
                                    key={label}
                                    className="flex items-center gap-2"
                                >
                                    <Icon
                                        name={icon}
                                        className={`text-xl ${color}`}
                                    />
                                    <dt className="flex-1 text-sm font-medium text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="text-label-lg tabular-nums">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <Character className="hidden h-24 w-auto shrink-0 min-[400px]:block" />
                    </div>
                    <p className="mt-3 text-sm font-medium text-muted-foreground">
                        {schoolClass.students} siswa aktif
                    </p>
                </Panel>

                <nav
                    aria-label="Kelola kelas"
                    className="overflow-hidden rounded-lg border border-border bg-card shadow-card"
                >
                    <h2 className="px-4 pt-4 pb-2 text-headline-sm">
                        Kelola kelas
                    </h2>
                    <Row
                        href={approvals.url()}
                        icon="fact_check"
                        label="Persetujuan pengajuan"
                        extra={
                            pending > 0 ? (
                                <Chip
                                    tone="perhatian"
                                    label={`${pending} menunggu`}
                                />
                            ) : undefined
                        }
                    />
                    <Row
                        href={classAttendance.url(schoolClass.id)}
                        icon="groups"
                        label="Kontrol kehadiran hari ini"
                    />
                    <Row
                        href={selfies.url()}
                        icon="photo_camera"
                        label="Pemeriksaan swafoto"
                    />
                    <Row
                        href={recap.url()}
                        icon="bar_chart"
                        label="Rekap kelas"
                    />
                    <Row
                        href={correction.url()}
                        icon="edit"
                        label="Koreksi presensi"
                    />
                    <Row
                        href={announcement.url()}
                        icon="campaign"
                        label="Pengumuman kelas"
                        last={!promotion}
                    />
                    {promotion && (
                        <Row
                            href={homeroomPromotion.url()}
                            icon="school"
                            label="Kenaikan kelas"
                            extra={
                                <Chip
                                    tone={
                                        promotion.submitted
                                            ? 'hadir'
                                            : 'perhatian'
                                    }
                                    label={
                                        promotion.submitted
                                            ? 'Terkirim'
                                            : 'Perlu dikonfirmasi'
                                    }
                                />
                            }
                            last
                        />
                    )}
                </nav>
            </div>
        </UserLayout>
    );
}

function Row({
    href,
    icon,
    label,
    extra,
    last,
}: {
    href: string;
    icon: IconName;
    label: string;
    extra?: ReactNode;
    last?: boolean;
}) {
    return (
        <Link
            href={href}
            className={`flex min-h-14 items-center gap-3 px-4 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset ${last ? '' : 'border-b border-border'}`}
        >
            <Icon name={icon} className="text-primary" />
            <span className="min-w-0 flex-1 text-label-lg">{label}</span>
            {extra}
            <Icon name="chevron_right" className="text-muted-foreground" />
        </Link>
    );
}
