import { router } from '@inertiajs/react';
import { endOfMonth, format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import { ClassScopeSelect } from '@/components/panel/class-scope-select';
import { Table, TD, TH } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/user/form';
import { EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { attendance, index } from '@/routes/panel/reports';

type Group = 'guru' | 'pegawai' | 'kbm' | 'kelas' | 'sholat' | 'kegiatan';
type Filters = {
    group: Group;
    year?: number | null;
    school_class_id?: number | null;
    /** "semua" atau "jenjang-10": beberapa kelas sekaligus. */
    scope?: string | null;
    activity_id?: number | null;
    from: string;
    to: string;
};

const GROUPS: [Group, string][] = [
    ['guru', 'Kehadiran guru'],
    ['kbm', 'Kehadiran guru dalam KBM'],
    ['pegawai', 'Kehadiran tenaga kependidikan'],
    ['kelas', 'Kehadiran siswa'],
    ['sholat', 'Sholat siswa'],
    ['kegiatan', 'Kehadiran kelas kegiatan'],
];

const DAILY_NOTE =
    '% kehadiran = hari tanpa izin, sakit, dan alpa dibagi hari sekolah.';
const PERCENT_NOTE: Record<string, string> = {
    guru: DAILY_NOTE,
    pegawai: DAILY_NOTE,
    kbm: 'Hadir = ada jurnal mengajar untuk jam itu; T = masuk sesudah jam pelajaran mulai atau pulang sebelum selesai. % kehadiran = jam tanpa S, I/D, dan A dibagi jam KBM.',
    kelas: DAILY_NOTE,
    sholat: '% sholat = hadir dibagi hadir + tidak sholat; berhalangan tidak dihitung.',
    kegiatan: '% kehadiran = hadir dibagi jumlah sesi.',
};

type Summary = { label: string; value: string; tone: 'good' | 'warning' };

/** Rekap dan laporan (PA-04, FR-REP-01 sampai FR-REP-04): ringkasan, pratinjau jumlah per orang, unduh Excel. */
export default function Reports({
    filters,
    title,
    headings,
    rows,
    totalRow,
    summary,
    total,
    people,
    year,
    years,
    classes,
    activities,
    recapTemplate,
}: {
    filters: Filters;
    title: string | null;
    headings: string[];
    rows: (string | number | null)[][];
    totalRow: (string | number | null)[] | null;
    summary: Summary[] | null;
    /** Banyak baris; people = banyak orang yang dihitung. */
    total: number;
    people: number;
    /** Tahun ajaran yang dilaporkan dan semua yang sudah dimulai, dengan rentang tanggalnya. */
    year: number | null;
    years: { id: number; name: string; from: string; to: string }[];
    classes: { id: number; name: string }[];
    activities: { id: number; name: string }[];
    recapTemplate: boolean;
}) {
    // Rekap KBM diunduh di file jadwal Waka sendiri (sheet R-HD), jadi perlu file itu sudah diimpor.
    const noTemplate = filters.group === 'kbm' && !recapTemplate;
    const monthly =
        filters.from.slice(8) === '01' &&
        filters.from.slice(0, 7) === filters.to.slice(0, 7);
    const [period, setPeriod] = useState<'bulan' | 'rentang'>(
        monthly ? 'bulan' : 'rentang',
    );
    // Tahun ajaran yang sudah lewat: pilihan tanggal dibatasi ke tahun itu.
    const selectedYear = years.find(
        (item) => item.id === year && item.id === filters.year,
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
    // Kolom persentase selalu yang terakhir; di bawah 80% ditandai perlu perhatian.
    const percentAt = headings.length - 1;
    const cell = (value: string | number | null, i: number) =>
        i === percentAt && typeof value === 'number'
            ? `${String(value).replace('.', ',')}%`
            : (value ?? '-');
    const download = () =>
        attendance.url({
            query: Object.fromEntries(
                Object.entries({ ...filters, format: 'xlsx' }).filter(
                    ([, value]) => value,
                ),
            ),
        });

    return (
        <UserLayout title="Laporan kehadiran" panel>
            <Panel>
                <div className="grid gap-3 min-[840px]:grid-cols-3">
                    <Field id="group" label="Jenis laporan">
                        <Select
                            id="group"
                            value={filters.group}
                            onChange={(event) =>
                                go({
                                    group: event.target.value as Group,
                                    school_class_id: null,
                                    scope: null,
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
                    </Field>
                    {years.length > 1 && (
                        <Field id="year" label="Tahun ajaran">
                            <Select
                                id="year"
                                value={year ?? ''}
                                onChange={(event) => {
                                    const next = years.find(
                                        (item) =>
                                            item.id ===
                                            Number(event.target.value),
                                    );

                                    if (next) {
                                        setPeriod('rentang');
                                        go({
                                            year: next.id,
                                            school_class_id: null,
                                            from: next.from,
                                            to: next.to,
                                        });
                                    }
                                }}
                            >
                                {years.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                    )}
                    {needsClass && (
                        <Field id="class" label="Kelas">
                            <ClassScopeSelect
                                id="class"
                                classes={classes}
                                placeholder="Pilih kelas"
                                value={
                                    filters.scope ??
                                    String(filters.school_class_id ?? '')
                                }
                                onChange={(event) => {
                                    const classId = Number(event.target.value);
                                    go({
                                        school_class_id: classId || null,
                                        scope: classId
                                            ? null
                                            : event.target.value,
                                    });
                                }}
                            />
                        </Field>
                    )}
                    {needsActivity && (
                        <Field id="activity" label="Kelas kegiatan">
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
                        </Field>
                    )}
                    <Field id="period" label="Periode">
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
                    </Field>
                    {period === 'bulan' ? (
                        <Field id="month" label="Bulan">
                            <Input
                                id="month"
                                type="month"
                                value={filters.from.slice(0, 7)}
                                min={selectedYear?.from.slice(0, 7)}
                                max={(
                                    selectedYear?.to ??
                                    format(new Date(), 'yyyy-MM')
                                ).slice(0, 7)}
                                onChange={(event) =>
                                    setMonth(event.target.value)
                                }
                                className="h-13"
                            />
                        </Field>
                    ) : (
                        <div className="grid grid-cols-2 gap-3 min-[840px]:col-span-2">
                            <Field id="from" label="Dari tanggal">
                                <Input
                                    id="from"
                                    type="date"
                                    value={filters.from}
                                    min={selectedYear?.from}
                                    max={selectedYear?.to}
                                    onChange={(event) =>
                                        event.target.value &&
                                        go({ from: event.target.value })
                                    }
                                    className="h-13"
                                />
                            </Field>
                            <Field id="to" label="Sampai tanggal">
                                <Input
                                    id="to"
                                    type="date"
                                    value={filters.to}
                                    min={filters.from}
                                    max={selectedYear?.to}
                                    onChange={(event) =>
                                        event.target.value &&
                                        go({ to: event.target.value })
                                    }
                                    className="h-13"
                                />
                            </Field>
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
                                {people} orang
                            </p>
                            {filters.scope && (
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Layar menampilkan jumlah tiap kelas.
                                    Unduhannya satu file, satu lembar per kelas.
                                </p>
                            )}
                            {filters.group === 'kbm' && (
                                <p className="mt-1 max-w-prose text-sm text-muted-foreground">
                                    {noTemplate
                                        ? 'Unduhan memakai file jadwal dari Waka (sheet R-HD). Impor file itu di Jadwal pelajaran dulu.'
                                        : 'Unduhan berupa file jadwal Waka dengan sheet R-HD terisi; persentase, peringkat, dan grafik dihitung oleh file itu.'}
                                </p>
                            )}
                        </div>
                        <Button
                            asChild
                            className={cn(
                                'min-h-12',
                                (!total || noTemplate) &&
                                    'pointer-events-none opacity-50',
                            )}
                        >
                            <a
                                href={download()}
                                aria-disabled={!total || noTemplate}
                                tabIndex={!total || noTemplate ? -1 : undefined}
                            >
                                <Icon name="download" />
                                Unduh Excel
                            </a>
                        </Button>
                    </div>

                    {summary && (
                        <dl className="grid grid-cols-3 gap-2 min-[600px]:gap-3">
                            {summary.map((item) => (
                                <div
                                    key={item.label}
                                    className="flex flex-col justify-between rounded-lg border border-border bg-card p-3 shadow-card min-[600px]:p-4"
                                >
                                    <dt className="text-label-sm text-muted-foreground min-[600px]:text-label-md">
                                        {item.label}
                                    </dt>
                                    <dd
                                        className={cn(
                                            'mt-1 text-headline-sm tabular-nums min-[600px]:text-headline-md',
                                            item.tone === 'warning'
                                                ? 'text-destructive'
                                                : 'text-primary',
                                        )}
                                    >
                                        {item.value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    )}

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
                                <p className="border-t border-border px-4 py-3 text-sm font-medium text-muted-foreground">
                                    {total > rows.length &&
                                        `Menampilkan ${rows.length} dari ${total} baris; baris Jumlah dihitung dari semuanya. `}
                                    {PERCENT_NOTE[filters.group]} Merah: di
                                    bawah 80%.
                                </p>
                            }
                        >
                            {[...rows, ...(totalRow ? [totalRow] : [])].map(
                                (row, r) => (
                                    <tr
                                        key={r}
                                        className={cn(
                                            r === rows.length &&
                                                'bg-background font-semibold',
                                        )}
                                    >
                                        {row.map((value, i) => (
                                            <td
                                                key={i}
                                                className={cn(
                                                    TD,
                                                    i === 1
                                                        ? 'min-w-40 text-base font-medium'
                                                        : 'whitespace-nowrap',
                                                    i > 2 &&
                                                        'text-right tabular-nums',
                                                    i === percentAt &&
                                                        typeof value ===
                                                            'number' &&
                                                        value < 80 &&
                                                        'font-semibold text-destructive',
                                                )}
                                            >
                                                {cell(value, i)}
                                            </td>
                                        ))}
                                    </tr>
                                ),
                            )}
                        </Table>
                    )}
                </>
            )}
        </UserLayout>
    );
}
