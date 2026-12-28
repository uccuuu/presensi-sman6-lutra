import { router } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/user/form';
import { EmptyState } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { homeroom } from '@/routes';
import { recap } from '@/routes/homeroom';
import { attendance as report } from '@/routes/panel/reports';

type Row = {
    name: string;
    hadir: number;
    terlambat: number;
    izin: number;
    sakit: number;
    alpa: number;
    tidak_sholat: number;
    berhalangan: number;
};
type Props = {
    class: { id: number; name: string };
    period: 'bulan' | 'bulan-lalu' | 'tahun';
    from: string;
    to: string;
    yearName: string | null;
    rows: Row[];
};

const COLUMNS: [keyof Row, string, string][] = [
    ['hadir', 'H', 'Hadir'],
    ['terlambat', 'T', 'Terlambat'],
    ['izin', 'I', 'Izin'],
    ['sakit', 'S', 'Sakit'],
    ['alpa', 'A', 'Alpa'],
    ['tidak_sholat', 'TS', 'Tidak sholat'],
    ['berhalangan', 'B', 'Berhalangan'],
];

/** Rekap kelas perwalian untuk rapor (PU-19, FR-REP-04). Unduhan berupa Excel rekap jumlah. */
export default function Recap({
    class: schoolClass,
    period,
    from,
    to,
    yearName,
    rows,
}: Props) {
    const download = (group: 'kelas' | 'sholat') =>
        report.url({
            query: {
                group,
                school_class_id: schoolClass.id,
                from,
                to,
                format: 'xlsx',
            },
        });

    return (
        <UserLayout
            title={`Rekap kelas ${schoolClass.name}`}
            back={homeroom.url()}
        >
            <div className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card min-[1280px]:flex-row min-[1280px]:items-end">
                <div className="grid gap-2 min-[1280px]:w-72">
                    <Label htmlFor="periode">Periode rekap</Label>
                    <Select
                        id="periode"
                        value={period}
                        onChange={(e) =>
                            router.get(
                                recap.url({
                                    query: { periode: e.target.value },
                                }),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <option value="bulan">Bulan ini</option>
                        <option value="bulan-lalu">Bulan lalu</option>
                        <option value="tahun">
                            Tahun ajaran {yearName ?? ''}
                        </option>
                    </Select>
                </div>
                <div className="grid flex-1 grid-cols-1 gap-2 min-[700px]:grid-cols-2">
                    <Button asChild variant="outline">
                        <a href={download('kelas')}>
                            <Icon name="download" />
                            Unduh rekap kehadiran
                        </a>
                    </Button>
                    <Button asChild variant="outline">
                        <a href={download('sholat')}>
                            <Icon name="download" />
                            Unduh rekap sholat
                        </a>
                    </Button>
                </div>
            </div>

            <p className="text-sm font-medium text-muted-foreground">
                {COLUMNS.map(([, short, long]) => `${short}: ${long}`).join(
                    ' · ',
                )}
            </p>

            {rows.length === 0 ? (
                <EmptyState title="Belum ada siswa" />
            ) : (
                <>
                    {/* Ponsel: kartu per siswa. Tablet ke atas: tabel. */}
                    <ul className="grid grid-cols-1 gap-2 md:hidden">
                        {rows.map((row) => (
                            <li
                                key={row.name}
                                className="rounded-lg border border-border bg-card p-3 shadow-card"
                            >
                                <p className="text-label-lg">{row.name}</p>
                                <dl className="mt-2 grid grid-cols-7 gap-1 text-center">
                                    {COLUMNS.map(([key, short, long]) => (
                                        <div
                                            key={key}
                                            className="flex flex-col"
                                        >
                                            <dt
                                                className="text-label-sm text-muted-foreground"
                                                title={long}
                                            >
                                                {short}
                                            </dt>
                                            <dd className="text-label-md tabular-nums">
                                                {row[key]}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            </li>
                        ))}
                    </ul>
                    <div className="hidden overflow-x-auto rounded-lg border border-border bg-card shadow-card md:block">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-accent text-label-md">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        Nama
                                    </th>
                                    {COLUMNS.map(([key, short, long]) => (
                                        <th
                                            key={key}
                                            scope="col"
                                            className="px-2 py-3 text-center"
                                            title={long}
                                        >
                                            <abbr
                                                title={long}
                                                className="no-underline"
                                            >
                                                {short}
                                            </abbr>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {rows.map((row) => (
                                    <tr key={row.name}>
                                        <th
                                            scope="row"
                                            className="px-4 py-3 font-semibold"
                                        >
                                            {row.name}
                                        </th>
                                        {COLUMNS.map(([key]) => (
                                            <td
                                                key={key}
                                                className="px-2 py-3 text-center tabular-nums"
                                            >
                                                {row[key]}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
        </UserLayout>
    );
}
