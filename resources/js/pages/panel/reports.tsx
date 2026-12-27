import { router } from '@inertiajs/react';
import { endOfMonth, format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { Table, TD, TH } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/user/form';
import { EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { attendance, index } from '@/routes/panel/reports';

type Group = 'guru' | 'pegawai' | 'kelas' | 'sholat' | 'kegiatan';
type Filters = {
    group: Group;
    school_class_id?: number | null;
    activity_id?: number | null;
    from: string;
    to: string;
};

const GROUPS: [Group, string][] = [
    ['guru', 'Kehadiran guru'],
    ['pegawai', 'Kehadiran tenaga kependidikan'],
    ['kelas', 'Kehadiran siswa per kelas'],
    ['sholat', 'Sholat siswa per kelas'],
    ['kegiatan', 'Kehadiran kelas kegiatan'],
];

/** Rekap dan laporan (PA-04, FR-REP-01 sampai FR-REP-04): pratinjau di layar, unduh PDF berkop atau Excel. */
export default function Reports({
    filters,
    title,
    headings,
    rows,
    total,
    classes,
    activities,
}: {
    filters: Filters;
    title: string | null;
    headings: string[];
    rows: (string | number | null)[][];
    total: number;
    classes: { id: number; name: string }[];
    activities: { id: number; name: string }[];
}) {
    const monthly =
        filters.from.slice(8) === '01' &&
        filters.from.slice(0, 7) === filters.to.slice(0, 7);
    const [period, setPeriod] = useState<'bulan' | 'rentang'>(
        monthly ? 'bulan' : 'rentang',
    );
    const needsClass = filters.group === 'kelas' || filters.group === 'sholat';
    const needsActivity = filters.group === 'kegiatan';

    const go = (changes: Partial<Filters>) => {
        const next = { ...filters, ...changes };

        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries(next).filter(([, value]) => value),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const setMonth = (month: string) => {
        if (!month) {
            return;
        }

        const start = parseISO(`${month}-01`);
        const today = format(new Date(), 'yyyy-MM-dd');
        const end = format(endOfMonth(start), 'yyyy-MM-dd');
        go({ from: `${month}-01`, to: end > today ? today : end });
    };
    const download = (fileFormat: 'pdf' | 'xlsx') =>
        attendance.url({
            query: Object.fromEntries(
                Object.entries({ ...filters, format: fileFormat }).filter(
                    ([, value]) => value,
                ),
            ),
        });

    return (
        <UserLayout title="Laporan kehadiran" panel>
            <Panel>
                <div className="grid gap-3 min-[840px]:grid-cols-3">
                    <div className="grid gap-2">
                        <Label htmlFor="group">Jenis laporan</Label>
                        <Select
                            id="group"
                            value={filters.group}
                            onChange={(event) =>
                                go({
                                    group: event.target.value as Group,
                                    school_class_id: null,
                                    activity_id: null,
                                })
                            }
                        >
                            {GROUPS.map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </Select>
                    </div>
                    {needsClass && (
                        <div className="grid gap-2">
                            <Label htmlFor="class">Kelas</Label>
                            <Select
                                id="class"
                                value={filters.school_class_id ?? ''}
                                onChange={(event) =>
                                    go({
                                        school_class_id:
                                            Number(event.target.value) || null,
                                    })
                                }
                            >
                                <option value="">Pilih kelas</option>
                                {classes.map((schoolClass) => (
                                    <option
                                        key={schoolClass.id}
                                        value={schoolClass.id}
                                    >
                                        {schoolClass.name}
                                    </option>
                                ))}
                            </Select>
                        </div>
                    )}
                    {needsActivity && (
                        <div className="grid gap-2">
                            <Label htmlFor="activity">Kelas kegiatan</Label>
                            <Select
                                id="activity"
                                value={filters.activity_id ?? ''}
                                onChange={(event) =>
                                    go({
                                        activity_id:
                                            Number(event.target.value) || null,
                                    })
                                }
                            >
                                <option value="">Pilih kegiatan</option>
                                {activities.map((activity) => (
                                    <option
                                        key={activity.id}
                                        value={activity.id}
                                    >
                                        {activity.name}
                                    </option>
                                ))}
                            </Select>
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="period">Periode</Label>
                        <Select
                            id="period"
                            value={period}
                            onChange={(event) =>
                                setPeriod(
                                    event.target.value as 'bulan' | 'rentang',
                                )
                            }
                        >
                            <option value="bulan">Bulanan</option>
                            <option value="rentang">
                                Rentang tanggal (mis. satu semester)
                            </option>
                        </Select>
                    </div>
                    {period === 'bulan' ? (
                        <div className="grid gap-2">
                            <Label htmlFor="month">Bulan</Label>
                            <Input
                                id="month"
                                type="month"
                                value={filters.from.slice(0, 7)}
                                max={format(new Date(), 'yyyy-MM')}
                                onChange={(event) =>
                                    setMonth(event.target.value)
                                }
                                className="h-13"
                            />
                        </div>
                    ) : (
                        <div className="grid grid-cols-2 gap-3 min-[840px]:col-span-2">
                            <div className="grid gap-2">
                                <Label htmlFor="from">Dari tanggal</Label>
                                <Input
                                    id="from"
                                    type="date"
                                    value={filters.from}
                                    onChange={(event) =>
                                        event.target.value &&
                                        go({ from: event.target.value })
                                    }
                                    className="h-13"
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="to">Sampai tanggal</Label>
                                <Input
                                    id="to"
                                    type="date"
                                    value={filters.to}
                                    min={filters.from}
                                    onChange={(event) =>
                                        event.target.value &&
                                        go({ to: event.target.value })
                                    }
                                    className="h-13"
                                />
                            </div>
                        </div>
                    )}
                </div>
            </Panel>

            {!title ? (
                <EmptyState
                    title={needsClass ? 'Pilih kelas' : 'Pilih kelas kegiatan'}
                    description="Rekap tampil di sini setelah pilihan dilengkapi."
                />
            ) : (
                <>
                    <div className="flex flex-col gap-3 min-[840px]:flex-row min-[840px]:items-center min-[840px]:justify-between">
                        <div>
                            <h2 className="text-headline-sm">{title}</h2>
                            <p className="text-sm font-medium text-muted-foreground">
                                {format(parseISO(filters.from), 'd MMM yyyy', {
                                    locale: id,
                                })}{' '}
                                –{' '}
                                {format(parseISO(filters.to), 'd MMM yyyy', {
                                    locale: id,
                                })}
                                {' · '}
                                {total} orang
                            </p>
                        </div>
                        <div className="flex flex-col gap-3 min-[600px]:flex-row">
                            <Button
                                asChild
                                variant="outline"
                                className={cn(
                                    'min-h-12',
                                    !total && 'pointer-events-none opacity-50',
                                )}
                            >
                                <a href={download('xlsx')}>
                                    <Icon name="download" />
                                    Unduh Excel
                                </a>
                            </Button>
                            <Button
                                asChild
                                className={cn(
                                    'min-h-12',
                                    !total && 'pointer-events-none opacity-50',
                                )}
                            >
                                <a href={download('pdf')}>
                                    <Icon name="download" />
                                    Unduh PDF berkop
                                </a>
                            </Button>
                        </div>
                    </div>

                    {total === 0 ? (
                        <EmptyState
                            title="Belum ada data"
                            description="Tidak ada anggota pada pilihan ini."
                        />
                    ) : (
                        <Table
                            head={
                                <tr>
                                    {headings.map((heading, i) => (
                                        <th
                                            key={heading}
                                            className={cn(
                                                TH,
                                                i > 2 && 'text-right',
                                            )}
                                        >
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            }
                            footer={
                                total > rows.length ? (
                                    <p className="border-t border-border px-4 py-3 text-sm font-medium text-muted-foreground">
                                        Menampilkan {rows.length} dari {total}{' '}
                                        baris. Unduh berkas untuk melihat
                                        semuanya.
                                    </p>
                                ) : undefined
                            }
                        >
                            {rows.map((row) => (
                                <tr key={String(row[0])}>
                                    {row.map((cell, i) => (
                                        <td
                                            key={i}
                                            className={cn(
                                                TD,
                                                i === 1
                                                    ? 'min-w-40 text-base font-medium'
                                                    : 'whitespace-nowrap',
                                                i > 2 &&
                                                    'text-right tabular-nums',
                                            )}
                                        >
                                            {cell ?? '-'}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </Table>
                    )}
                </>
            )}
        </UserLayout>
    );
}
