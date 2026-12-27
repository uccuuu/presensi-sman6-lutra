import { Link, router, usePage, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Button } from '@/components/ui/button';
import { OnSiteCapture } from '@/components/user/on-site-capture';
import { Chip, StatusChip, Character } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { beranda } from '@/routes';
import { index as activities } from '@/routes/activities';
import { store } from '@/routes/attendance';
import { index as prayers } from '@/routes/prayers';
import type { Area, PrayerToday, SessionInfo, Today } from '@/types/app';

type Props = {
    today: Today;
    area: Area | null;
    nextPrayer: PrayerToday | null;
    activityToday: SessionInfo | null;
    isStudent: boolean;
};

type Kind = 'masuk' | 'pulang';

/** Presensi harian: pilih jenis, lalu peta dan swafoto (PU-04). */
export default function Attendance({
    today,
    area,
    nextPrayer,
    activityToday,
    isStudent,
}: Props) {
    const day = today.schoolDay;
    const pastCheckOut = day !== null && today.now >= day.check_out;
    const canMasuk =
        day !== null && !today.masuk && today.now < day.check_in_until;
    const masukClosed = day !== null && !today.masuk && !canMasuk;
    const canPulang =
        day !== null && !today.pulang && (pastCheckOut || today.earlyLeave);
    // Pilihan pengguna berlaku selama jenis itu masih terbuka; tanpa pilihan, masuk didahulukan.
    const [picked, setPicked] = useState<Kind | null>(null);
    const kind =
        picked === 'pulang' && canPulang
            ? 'pulang'
            : canMasuk
              ? 'masuk'
              : canPulang
                ? 'pulang'
                : null;
    const [capturing, setCapturing] = useState<Kind | null>(null);
    const { prays } = usePage().props.auth;
    // Jam buka dan tutup dihitung server; diperbarui selama halaman terbuka.
    usePoll(60_000, { only: ['today'], onNetworkError: () => false });

    if (capturing) {
        const label = capturing === 'pulang' ? 'Absen Pulang' : 'Absen Masuk';

        return (
            <UserLayout title={label} width="narrow">
                <OnSiteCapture
                    title={label}
                    area={area}
                    url={store.url()}
                    data={{ type: capturing }}
                    onCancel={() => setCapturing(null)}
                    onDone={() => router.visit(beranda.url())}
                />
            </UserLayout>
        );
    }

    return (
        <UserLayout title="Presensi">
            <section className="flex items-center gap-3 rounded-xl border border-border bg-card p-4 shadow-card">
                <div className="min-w-0 flex-1">
                    {day ? (
                        <>
                            <Chip
                                tone={
                                    canMasuk || canPulang ? 'hadir' : 'netral'
                                }
                                icon="schedule"
                                label={
                                    canMasuk || canPulang
                                        ? 'Sedang dibuka'
                                        : today.masuk && today.pulang
                                          ? 'Selesai hari ini'
                                          : masukClosed && !today.pulang
                                            ? 'Masuk ditutup'
                                            : 'Belum dibuka'
                                }
                            />
                            <p className="mt-2 text-headline-md">
                                {canMasuk ? 'Absen Masuk' : 'Absen Pulang'}
                            </p>
                            <p className="text-sm font-medium text-muted-foreground">
                                {masukClosed && !canPulang && !today.pulang
                                    ? `Absen masuk ditutup ${day.check_in_until}. Absen pulang dibuka ${day.check_out}.`
                                    : today.masuk && !today.pulang && !canPulang
                                      ? `Dibuka pukul ${day.check_out}`
                                      : `Jam sekolah ${day.check_in} sampai ${day.check_out}`}
                            </p>
                        </>
                    ) : (
                        <>
                            <Chip tone="netral" icon="event" label="Libur" />
                            <p className="mt-2 text-headline-md">
                                Hari ini bukan hari sekolah
                            </p>
                            <p className="text-sm font-medium text-muted-foreground">
                                Presensi harian tidak dibuka.
                            </p>
                        </>
                    )}
                </div>
                <Character className="h-24 w-auto shrink-0" />
            </section>

            <section aria-labelledby="jenis">
                <h2 id="jenis" className="mb-2 text-headline-sm">
                    Pilih jenis presensi
                </h2>
                <div
                    className="grid grid-cols-1 gap-2 lg:grid-cols-2"
                    role="radiogroup"
                    aria-labelledby="jenis"
                >
                    <Option
                        icon="fingerprint"
                        title="Masuk"
                        detail={
                            today.masuk
                                ? `Tercatat ${today.masuk}`
                                : day
                                  ? today.now < day.check_in_until
                                      ? `Dibuka sampai ${day.check_in_until}`
                                      : `Ditutup ${day.check_in_until}`
                                  : 'Tidak dibuka'
                        }
                        done={today.masuk !== null}
                        status={today.masuk ? today.status : null}
                        disabled={!canMasuk}
                        selected={kind === 'masuk'}
                        onSelect={() => setPicked('masuk')}
                    />
                    <Option
                        icon="logout"
                        title="Pulang"
                        detail={
                            today.pulang
                                ? `Tercatat ${today.pulang}`
                                : day
                                  ? today.earlyLeave
                                      ? 'Cepat pulang disetujui'
                                      : `Dibuka ${day.check_out}`
                                  : 'Tidak dibuka'
                        }
                        done={today.pulang !== null}
                        disabled={!canPulang}
                        selected={kind === 'pulang'}
                        onSelect={() => setPicked('pulang')}
                    />
                    {prays && (
                        <LinkRow
                            href={prayers.url()}
                            icon="mosque"
                            title="Sholat"
                            detail={
                                nextPrayer
                                    ? `${nextPrayer.label} ${nextPrayer.state === 'dibuka' ? 'sedang dibuka' : `dibuka ${nextPrayer.starts_at}`}`
                                    : 'Lihat sholat hari ini'
                            }
                        />
                    )}
                    {isStudent && (
                        <LinkRow
                            href={activities.url()}
                            icon="groups"
                            title="Kegiatan"
                            detail={
                                activityToday
                                    ? `${activityToday.activity} ${activityToday.starts_at}–${activityToday.ends_at}`
                                    : 'Tidak ada sesi hari ini'
                            }
                        />
                    )}
                </div>
            </section>

            {kind && (
                <Button
                    className="w-full md:ml-auto md:w-auto md:min-w-64"
                    onClick={() => setCapturing(kind)}
                >
                    <Icon name="map" />
                    Lanjut ke peta
                </Button>
            )}
        </UserLayout>
    );
}

function Option(props: {
    icon: IconName;
    title: string;
    detail: string;
    done: boolean;
    status?: string | null;
    disabled: boolean;
    selected: boolean;
    onSelect: () => void;
}) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={props.selected}
            disabled={props.disabled}
            onClick={props.onSelect}
            className={cn(
                'flex min-h-16 w-full cursor-pointer items-center gap-3 rounded-lg border bg-card p-3 text-left shadow-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed',
                props.selected ? 'border-2 border-primary' : 'border-border',
                props.disabled && !props.done && 'opacity-70',
            )}
        >
            <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                <Icon name={props.icon} />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block text-label-lg">{props.title}</span>
                <span className="block text-sm font-medium text-muted-foreground">
                    {props.detail}
                </span>
            </span>
            {props.done ? (
                props.status ? (
                    <StatusChip status={props.status} />
                ) : (
                    <StatusChip status="hadir" />
                )
            ) : props.selected ? (
                <Icon name="check_circle" className="text-primary" />
            ) : null}
        </button>
    );
}

function LinkRow({
    href,
    icon,
    title,
    detail,
}: {
    href: string;
    icon: IconName;
    title: string;
    detail: string;
}) {
    return (
        <Link
            href={href}
            className="flex min-h-16 items-center gap-3 rounded-lg border border-border bg-card p-3 shadow-card hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                <Icon name={icon} />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block text-label-lg">{title}</span>
                <span className="block truncate text-sm font-medium text-muted-foreground">
                    {detail}
                </span>
            </span>
            <Icon name="chevron_right" className="text-muted-foreground" />
        </Link>
    );
}
