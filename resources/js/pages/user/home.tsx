import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { IdentityCard, initials } from '@/components/user/identity-card';
import { Chip, longDate, Panel, StatusChip } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { index as activities } from '@/routes/activities';
import { index as announcements } from '@/routes/announcements';
import { index as attendance } from '@/routes/attendance';
import { index as leaveRequests } from '@/routes/leave-requests';
import { index as prayers } from '@/routes/prayers';
import type { IdentityCard as Card, PrayerToday, Today } from '@/types/app';

type Props = {
    card: Card;
    today: Today;
    prayers: PrayerToday[];
    announcement: { id: number; title: string } | null;
};

export default function Home({
    card,
    today,
    prayers: prayerList,
    announcement,
}: Props) {
    const isStudent = card.kind === 'siswa';

    return (
        <UserLayout
            title="Beranda"
            header={
                <div className="flex min-w-0 items-center gap-3">
                    <span
                        aria-hidden="true"
                        className="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-accent text-headline-sm text-primary"
                    >
                        {initials(card.name)}
                    </span>
                    <div className="min-w-0">
                        <h1 className="truncate text-headline-sm">
                            Halo, {card.name.split(' ')[0]}
                        </h1>
                        <p className="truncate text-sm font-medium text-muted-foreground">
                            {card.class ??
                                (card.kind === 'guru'
                                    ? 'Guru'
                                    : card.kind === 'pegawai'
                                      ? 'Pegawai'
                                      : 'Siswa')}
                        </p>
                    </div>
                </div>
            }
        >
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start">
                <div className="flex min-w-0 flex-col gap-4">
                    <IdentityCard card={card} />
                    <TodayCard today={today} />
                </div>

                <div className="flex min-w-0 flex-col gap-4">
                    <Panel title="Menu">
                        <div className="grid grid-cols-3 gap-2 min-[360px]:grid-cols-4 lg:grid-cols-3 xl:grid-cols-4">
                            {isStudent && (
                                <MenuLink
                                    href={prayers.url()}
                                    icon="mosque"
                                    label="Sholat"
                                />
                            )}
                            {isStudent && (
                                <MenuLink
                                    href={activities.url()}
                                    icon="groups"
                                    label="Kegiatan"
                                />
                            )}
                            <MenuLink
                                href={leaveRequests.url()}
                                icon="description"
                                label="Pengajuan"
                            />
                            <MenuLink
                                href={announcements.url()}
                                icon="campaign"
                                label="Pengumuman"
                            />
                            <Guide />
                        </div>
                    </Panel>

                    {prayerList.length > 0 && (
                        <Panel
                            title="Sholat hari ini"
                            action={
                                <Link
                                    href={prayers.url()}
                                    className="inline-flex min-h-12 items-center text-label-md text-primary hover:underline"
                                >
                                    Buka
                                </Link>
                            }
                        >
                            <ul className="divide-y divide-border">
                                {prayerList.map((prayer) => (
                                    <li
                                        key={prayer.type}
                                        className="flex min-h-14 items-center gap-3 py-2"
                                    >
                                        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                                            <Icon name="mosque" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-label-lg">
                                                {prayer.label}
                                            </p>
                                            <p className="text-sm font-medium text-muted-foreground">
                                                {prayer.recorded_at ??
                                                    `${prayer.starts_at} – ${prayer.ends_at}`}
                                            </p>
                                        </div>
                                        {prayer.status ? (
                                            <StatusChip
                                                status={prayer.status}
                                            />
                                        ) : prayer.state === 'dibuka' ? (
                                            <Chip
                                                tone="keterangan"
                                                icon="schedule"
                                                label="Dibuka"
                                            />
                                        ) : prayer.state === 'lewat' ? (
                                            <Chip tone="netral" label="Lewat" />
                                        ) : (
                                            <Chip
                                                tone="netral"
                                                label="Belum dibuka"
                                            />
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}

                    <Link
                        href={announcements.url()}
                        className="flex min-h-16 items-center gap-3 rounded-lg border border-yellow bg-yellow-container p-4 shadow-card hover:brightness-[0.98] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-yellow text-navy">
                            <Icon name="campaign" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-label-lg">
                                {announcement?.title ?? 'Belum ada pengumuman'}
                            </p>
                            <p className="text-sm font-medium text-muted-foreground">
                                Lihat semua pengumuman
                            </p>
                        </div>
                        <Icon
                            name="chevron_right"
                            className="text-muted-foreground"
                        />
                    </Link>
                </div>
            </div>
        </UserLayout>
    );
}

function TodayCard({ today }: { today: Today }) {
    const done = today.masuk && today.pulang;

    return (
        <section className="flex flex-col gap-4 rounded-xl bg-primary p-4 text-primary-foreground shadow-card">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="text-sm font-medium opacity-80">
                        Jadwal hari ini · {longDate(today.date)}
                    </p>
                    <p className="mt-1 text-headline-lg tabular-nums min-[360px]:text-display">
                        {today.schoolDay
                            ? `${today.schoolDay.check_in} – ${today.schoolDay.check_out}`
                            : 'Libur'}
                    </p>
                </div>
                {today.status && <StatusChip status={today.status} />}
            </div>
            {today.schoolDay && (
                <dl className="grid grid-cols-2 gap-2 text-sm">
                    <div className="rounded-md bg-white/15 px-3 py-2">
                        <dt className="font-medium opacity-80">Masuk</dt>
                        <dd className="text-label-lg tabular-nums">
                            {today.masuk ?? '—'}
                        </dd>
                    </div>
                    <div className="rounded-md bg-white/15 px-3 py-2">
                        <dt className="font-medium opacity-80">Pulang</dt>
                        <dd className="text-label-lg tabular-nums">
                            {today.pulang ?? '—'}
                        </dd>
                    </div>
                </dl>
            )}
            {today.schoolDay && !done && (
                <Button
                    asChild
                    className="w-full bg-yellow text-navy hover:bg-yellow/90"
                >
                    <Link href={attendance.url()}>
                        <Icon name="photo_camera" />
                        Absen sekarang
                    </Link>
                </Button>
            )}
        </section>
    );
}

function MenuLink({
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
            className="flex min-h-20 flex-col items-center justify-center gap-1 rounded-md text-center hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <span className="inline-flex size-11 items-center justify-center rounded-md bg-accent text-primary">
                <Icon name={icon} />
            </span>
            <span className="text-label-sm">{label}</span>
        </Link>
    );
}

function Guide() {
    const steps = [
        'Buka menu Absen saat jam masuk atau pulang.',
        'Izinkan lokasi, lalu tunggu sampai titik Anda di dalam area sekolah.',
        'Ambil swafoto dengan wajah di dalam garis bantu, lalu kirim.',
        'Tidak bisa hadir? Buat pengajuan izin atau sakit dengan surat orang tua.',
    ];

    return (
        <Dialog>
            <DialogTrigger className="flex min-h-20 cursor-pointer flex-col items-center justify-center gap-1 rounded-md text-center hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                <span className="inline-flex size-11 items-center justify-center rounded-md bg-accent text-primary">
                    <Icon name="help" />
                </span>
                <span className="text-label-sm">Panduan</span>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Cara absen</DialogTitle>
                <DialogDescription asChild>
                    <ol className="flex list-decimal flex-col gap-2 pl-5 text-left text-foreground">
                        {steps.map((step) => (
                            <li key={step}>{step}</li>
                        ))}
                    </ol>
                </DialogDescription>
            </DialogContent>
        </Dialog>
    );
}
