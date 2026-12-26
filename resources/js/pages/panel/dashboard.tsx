import { usePage } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { EmptyState, greeting, longDate, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';

type Group = {
    total: number;
    statuses: Partial<Record<string, number>>;
    not_yet: number;
};

type Summary = {
    date: string;
    groups: Record<'guru' | 'pegawai' | 'siswa', Group>;
    pending_leave_requests: number;
    late_today: { user_id: number; name: string; minutes: number }[];
    absent_today: { user_id: number; name: string }[];
    week: { date: string; percent: number }[];
};

const GROUPS: ['guru' | 'pegawai' | 'siswa', string, IconName][] = [
    ['guru', 'Guru', 'badge'],
    ['pegawai', 'Pegawai', 'manage_accounts'],
    ['siswa', 'Siswa', 'school'],
];

/** Empat kotak seperti Stitch PA-03: hadir, terlambat, keterangan (izin/sakit/dinas luar), alpa. */
const TILES: {
    label: string;
    icon: IconName;
    statuses: string[];
    tone: string;
}[] = [
    {
        label: 'Hadir',
        icon: 'check_circle',
        statuses: ['hadir', 'cepat_pulang'],
        tone: 'bg-status-hadir text-on-status-hadir',
    },
    {
        label: 'Terlambat',
        icon: 'schedule',
        statuses: ['terlambat'],
        tone: 'bg-status-perhatian text-on-status-perhatian',
    },
    {
        label: 'Keterangan',
        icon: 'description',
        statuses: ['izin', 'sakit', 'dinas_luar'],
        tone: 'bg-status-keterangan text-on-status-keterangan',
    },
    {
        label: 'Alpa',
        icon: 'cancel',
        statuses: ['alpa'],
        tone: 'bg-status-pelanggaran text-on-status-pelanggaran',
    },
];

/** Dasbor pemantauan pimpinan (PA-03, FR-REP-05). */
export default function Dashboard({
    summary,
    now,
}: {
    summary: Summary | null;
    now: string;
}) {
    const name = usePage().props.auth.user?.name ?? '';

    if (!summary) {
        return (
            <UserLayout title="Dasbor" panel>
                <EmptyState
                    title="Belum ada peran"
                    description="Akun ini belum diberi peran. Hubungi admin sekolah."
                />
            </UserLayout>
        );
    }

    return (
        <UserLayout title="Dasbor" panel>
            <section className="rounded-lg bg-primary px-5 py-5 text-primary-foreground shadow-card">
                <h2 className="text-headline-sm min-[600px]:text-headline-md">
                    {greeting(now)}, {name}
                </h2>
                <p className="mt-1 text-sm font-medium opacity-90">
                    {longDate(summary.date)}
                </p>
            </section>

            <div className="grid gap-4 min-[1100px]:grid-cols-3">
                {GROUPS.map(([key, label, icon]) => (
                    <GroupCard
                        key={key}
                        label={label}
                        icon={icon}
                        group={summary.groups[key]}
                    />
                ))}
            </div>

            <div className="grid gap-4 min-[840px]:grid-cols-[2fr_3fr]">
                <FollowUps summary={summary} />
                <WeekChart week={summary.week} />
            </div>
        </UserLayout>
    );
}

function GroupCard({
    label,
    icon,
    group,
}: {
    label: string;
    icon: IconName;
    group: Group;
}) {
    return (
        <Panel
            title={label}
            action={
                <span className="inline-flex size-10 items-center justify-center rounded-md bg-accent text-primary">
                    <Icon name={icon} />
                </span>
            }
        >
            <div className="grid grid-cols-2 gap-2 min-[600px]:grid-cols-4 min-[1100px]:grid-cols-2">
                {TILES.map((tile) => {
                    const count = tile.statuses.reduce(
                        (sum, status) => sum + (group.statuses[status] ?? 0),
                        0,
                    );

                    return (
                        <div
                            key={tile.label}
                            className={cn('rounded-md px-3 py-2', tile.tone)}
                        >
                            <p className="flex min-w-0 items-center gap-1 text-label-sm">
                                <Icon
                                    name={tile.icon}
                                    className="shrink-0 text-base"
                                />
                                <span className="truncate">{tile.label}</span>
                            </p>
                            <p className="text-headline-lg tabular-nums">
                                {count}
                            </p>
                        </div>
                    );
                })}
            </div>
            <p className="mt-3 text-sm font-medium text-muted-foreground">
                Belum absen {group.not_yet} dari {group.total} orang
            </p>
        </Panel>
    );
}

function FollowUps({ summary }: { summary: Summary }) {
    const absent = summary.absent_today;
    const items = [
        ...summary.late_today.map((late) => ({
            key: `late-${late.user_id}`,
            text: `${late.name} terlambat ${late.minutes} menit`,
        })),
        ...(absent.length
            ? [
                  {
                      key: 'absent',
                      text: `${absent.length}${absent.length >= 20 ? '+' : ''} orang alpa hari ini: ${absent
                          .slice(0, 3)
                          .map((person) => person.name)
                          .join(
                              ', ',
                          )}${absent.length > 3 ? ', dan lainnya' : ''}`,
                  },
              ]
            : []),
        ...(summary.pending_leave_requests
            ? [
                  {
                      key: 'leave',
                      text: `${summary.pending_leave_requests} pengajuan menunggu persetujuan`,
                  },
              ]
            : []),
    ];

    return (
        <Panel title="Perlu ditindaklanjuti">
            {items.length ? (
                <ul className="divide-y divide-border">
                    {items.map((item) => (
                        <li
                            key={item.key}
                            className="py-3 text-base first:pt-0 last:pb-0"
                        >
                            {item.text}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm font-medium text-muted-foreground">
                    Tidak ada yang perlu ditindaklanjuti hari ini.
                </p>
            )}
        </Panel>
    );
}

function WeekChart({ week }: { week: Summary['week'] }) {
    return (
        <Panel title="Kehadiran 7 hari terakhir">
            {week.length ? (
                <ol
                    className="flex h-48 items-end gap-2 min-[600px]:gap-4"
                    aria-label="Persentase hadir per hari"
                >
                    {week.map((day) => (
                        <li
                            key={day.date}
                            className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1"
                        >
                            <span className="text-label-sm tabular-nums">
                                {day.percent}%
                            </span>
                            <div className="flex w-full flex-1 items-end justify-center">
                                <span
                                    aria-hidden="true"
                                    className="w-full max-w-12 rounded-t-sm bg-primary"
                                    style={{
                                        height: `${Math.max(day.percent, 2)}%`,
                                    }}
                                />
                            </div>
                            <span className="text-label-sm text-muted-foreground">
                                {format(parseISO(day.date), 'EEE', {
                                    locale: id,
                                })}
                            </span>
                        </li>
                    ))}
                </ol>
            ) : (
                <p className="text-sm font-medium text-muted-foreground">
                    Belum ada data kehadiran minggu ini.
                </p>
            )}
        </Panel>
    );
}
