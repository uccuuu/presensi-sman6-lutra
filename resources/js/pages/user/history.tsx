import { router } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import {
    EmptyState,
    longDate,
    MethodChip,
    StatusChip,
} from '@/components/user/ui';
import type { AttendanceMethod } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { currentMonthWita } from '@/lib/date';
import { history } from '@/routes';
import type { AttendanceStatus } from '@/types/app';

type Check = { time: string; method: AttendanceMethod };

type Props = {
    month: string;
    summary: {
        hadir: number;
        terlambat: number;
        izin_sakit: number;
        alpa: number;
    };
    days: {
        date: string;
        status: AttendanceStatus;
        late_minutes: number | null;
        masuk: Check | null;
        pulang: Check | null;
    }[];
};

// Geser bulan "YYYY-MM" sebanyak n bulan.
function shiftMonth(month: string, n: number): string {
    const [year, mon] = month.split('-').map(Number);
    const date = new Date(year, mon - 1 + n, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

// Jam yang tidak ada tidak ditulis, agar baris tidak penuh tanda kosong.
function times(day: Props['days'][number]): string {
    const parts = [
        day.masuk && `Masuk ${day.masuk.time}`,
        day.pulang && `Pulang ${day.pulang.time}`,
        day.late_minutes && `terlambat ${day.late_minutes} menit`,
    ].filter(Boolean);

    const text = parts.join(' · ');

    return text
        ? text[0].toUpperCase() + text.slice(1)
        : 'Tidak ada catatan jam';
}

/** Riwayat presensi per bulan (PU-07). */
export default function History({ month, summary, days }: Props) {
    const thisMonth = currentMonthWita();
    const [busy, setBusy] = useState(false);
    const label = format(parseISO(month + '-01'), 'MMMM yyyy', { locale: id });

    function go(target: string) {
        router.get(
            history.url({ query: { bulan: target } }),
            {},
            {
                preserveScroll: true,
                replace: true, // ganti bulan tidak menambah langkah tombol kembali
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    }

    const step =
        'inline-flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-md text-primary hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:text-muted-foreground/50 disabled:hover:bg-transparent';

    return (
        <UserLayout title="Riwayat">
            <section
                aria-label="Ringkasan bulan"
                className="rounded-lg border border-border bg-card p-2 pb-4 shadow-card min-[600px]:p-3 min-[600px]:pb-5"
            >
                <div className="flex items-center justify-between gap-2">
                    <button
                        type="button"
                        onClick={() => go(shiftMonth(month, -1))}
                        disabled={busy}
                        aria-label="Bulan sebelumnya"
                        className={step}
                    >
                        <Icon name="chevron_right" className="rotate-180" />
                    </button>
                    <h2
                        aria-live="polite"
                        className="text-headline-sm capitalize min-[600px]:text-headline-md"
                    >
                        {label}
                    </h2>
                    <button
                        type="button"
                        onClick={() => go(shiftMonth(month, 1))}
                        disabled={busy || month >= thisMonth}
                        aria-label="Bulan berikutnya"
                        className={step}
                    >
                        <Icon name="chevron_right" />
                    </button>
                </div>

                <dl className="mt-2 grid grid-cols-4 divide-x divide-border border-t border-border pt-4">
                    {(
                        [
                            ['Hadir', summary.hadir, 'text-on-status-hadir'],
                            [
                                'Terlambat',
                                summary.terlambat,
                                'text-on-status-perhatian',
                            ],
                            [
                                'Izin/sakit',
                                summary.izin_sakit,
                                'text-on-status-keterangan',
                            ],
                            [
                                'Alpa',
                                summary.alpa,
                                'text-on-status-pelanggaran',
                            ],
                        ] as const
                    ).map(([name, value, color]) => (
                        <div
                            key={name}
                            className="flex min-w-0 flex-col-reverse items-center gap-0.5 px-1 text-center"
                        >
                            <dt className="text-label-sm text-muted-foreground">
                                {name}
                            </dt>
                            <dd
                                className={`text-headline-lg tabular-nums ${color}`}
                            >
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>

            <div
                aria-busy={busy}
                className={
                    busy
                        ? 'opacity-60 transition-opacity'
                        : 'transition-opacity'
                }
            >
                {days.length === 0 ? (
                    <EmptyState
                        title="Belum ada catatan"
                        description={`Tidak ada presensi pada ${label}.`}
                    />
                ) : (
                    <ul className="grid grid-cols-1 gap-2 lg:grid-cols-2">
                        {days.map((day) => (
                            <li
                                key={day.date}
                                className="flex items-center gap-3 rounded-lg border border-border bg-card p-3 shadow-card"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="text-label-lg">
                                        {longDate(day.date)}
                                    </p>
                                    <p className="text-sm font-medium text-muted-foreground tabular-nums">
                                        {times(day)}
                                    </p>
                                </div>
                                <div className="flex shrink-0 flex-col items-end gap-1">
                                    <StatusChip status={day.status} />
                                    <MethodChip
                                        method={
                                            day.masuk?.method ??
                                            day.pulang?.method ??
                                            null
                                        }
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </UserLayout>
    );
}
