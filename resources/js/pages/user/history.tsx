import { router } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { Icon } from '@/components/icon';
import { EmptyState, longDate, StatusChip } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { history } from '@/routes';
import type { AttendanceStatus } from '@/types/app';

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
        masuk: string | null;
        pulang: string | null;
    }[];
};

/** Riwayat presensi per bulan (PU-07). */
export default function History({ month, summary, days }: Props) {
    const thisMonth = new Date().toISOString().slice(0, 7);

    return (
        <UserLayout title="Riwayat">
            <label className="flex min-h-14 items-center gap-3 rounded-lg border border-border bg-card px-4 shadow-card focus-within:ring-2 focus-within:ring-ring md:max-w-sm">
                <Icon name="filter_list" className="text-muted-foreground" />
                <span className="flex-1">
                    <span className="block text-label-sm text-muted-foreground">
                        Bulan
                    </span>
                    <input
                        type="month"
                        value={month}
                        max={thisMonth}
                        onChange={(e) =>
                            e.target.value &&
                            router.get(
                                history.url({
                                    query: { bulan: e.target.value },
                                }),
                                {},
                                { preserveScroll: true },
                            )
                        }
                        className="min-h-11 w-full bg-transparent text-label-lg outline-none"
                        aria-label="Pilih bulan"
                    />
                </span>
            </label>

            <dl className="grid grid-cols-2 gap-2 md:grid-cols-4">
                {[
                    ['Hadir', summary.hadir, 'text-on-status-hadir'],
                    [
                        'Terlambat',
                        summary.terlambat,
                        'text-on-status-perhatian',
                    ],
                    [
                        'Izin atau sakit',
                        summary.izin_sakit,
                        'text-on-status-keterangan',
                    ],
                    ['Alpa', summary.alpa, 'text-on-status-pelanggaran'],
                ].map(([label, value, color]) => (
                    <div
                        key={label}
                        className="rounded-lg border border-border bg-card p-3 shadow-card"
                    >
                        <dt className="text-sm font-medium text-muted-foreground">
                            {label}
                        </dt>
                        <dd
                            className={`text-headline-lg tabular-nums ${color}`}
                        >
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>

            {days.length === 0 ? (
                <EmptyState
                    title="Belum ada catatan"
                    description={`Tidak ada presensi pada ${format(parseISO(month + '-01'), 'MMMM yyyy', { locale: id })}.`}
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
                                    Masuk {day.masuk ?? '—'} · Pulang{' '}
                                    {day.pulang ?? '—'}
                                    {day.late_minutes
                                        ? ` · terlambat ${day.late_minutes} menit`
                                        : ''}
                                </p>
                            </div>
                            <StatusChip status={day.status} />
                        </li>
                    ))}
                </ul>
            )}
        </UserLayout>
    );
}
