import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { ConfirmDialog, Table, TD, TH } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Select } from '@/components/user/form';
import { Chip, EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import {
    cancel,
    edit,
    open as openPeriod,
    process as processPeriod,
    reopen,
} from '@/routes/panel/promotions';
import { index as students } from '@/routes/panel/students';
import { copyClasses } from '@/routes/panel/years';

type ClassOption = { id: number; name: string; grade: number };
type OldClass = ClassOption & { students: number };
type Year = { id: number; name: string; classes: ClassOption[] };
type Row = {
    id: number;
    class: string;
    grade: number;
    homeroom: string | null;
    next: string | null;
    repeat: string | null;
    students: number;
    submitted_at: string | null;
    staying: number;
    leaving: number;
};
type Mapping = Record<
    number,
    { next_class_id: number | null; repeat_class_id: number | null }
>;

/** Usulan awal: kelas ke-n di tingkatnya dipetakan ke kelas ke-n di tingkat berikutnya. */
function suggest(classes: OldClass[], year: Year | undefined): Mapping {
    const byGrade = (grade: number) =>
        (year?.classes ?? []).filter((item) => item.grade === grade);

    return Object.fromEntries(
        classes.map((item) => {
            const position = classes
                .filter((other) => other.grade === item.grade)
                .indexOf(item);
            const next = byGrade(item.grade + 1);
            const same = byGrade(item.grade);

            return [
                item.id,
                {
                    next_class_id:
                        item.grade >= 12
                            ? null
                            : ((next[position] ?? next[0])?.id ?? null),
                    repeat_class_id:
                        (
                            same.find((other) => other.name === item.name) ??
                            same[position] ??
                            same[0]
                        )?.id ?? null,
                },
            ];
        }),
    );
}

/** Kenaikan kelas (PA-08, FR-DATA-03). */
export default function Promotion({
    activeYear,
    period,
    classes,
    years,
}: {
    activeYear: { id: number; name: string } | null;
    period: { id: number; to_year: string; classes: Row[] } | null;
    classes: OldClass[];
    years: Year[];
}) {
    return (
        <UserLayout title="Kenaikan kelas" back={students.url()} panel>
            {!activeYear ? (
                <EmptyState
                    figure="siswa"
                    title="Belum ada tahun ajaran aktif"
                    description="Aktifkan tahun ajaran di Data siswa dan kelas terlebih dulu."
                />
            ) : period ? (
                <Progress period={period} />
            ) : (
                <OpenForm
                    activeYear={activeYear}
                    classes={classes}
                    years={years}
                />
            )}
        </UserLayout>
    );
}

function OpenForm({
    activeYear,
    classes,
    years,
}: {
    activeYear: { id: number; name: string };
    classes: OldClass[];
    years: Year[];
}) {
    const [yearId, setYearId] = useState<number | null>(years[0]?.id ?? null);
    const year = years.find((item) => item.id === yearId);
    // Usulan otomatis ditimpa pilihan admin; kelas yang baru disalin langsung ikut diusulkan.
    const [choices, setChoices] = useState<
        Record<number, Partial<Mapping[number]>>
    >({});
    const suggested = suggest(classes, year);
    const mapping: Mapping = Object.fromEntries(
        classes.map((item) => [
            item.id,
            { ...suggested[item.id], ...choices[item.id] },
        ]),
    );
    const [saving, setSaving] = useState(false);
    const busy = {
        preserveScroll: true,
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
    };
    const errors = usePage().props.errors as Record<string, string>;

    if (years.length === 0) {
        return (
            <EmptyState
                figure="siswa"
                title="Tahun ajaran tujuan belum ada"
                description={`Buat tahun ajaran setelah ${activeYear.name} di Data siswa dan kelas (tab Kelas, tombol Tahun ajaran), tidak perlu diaktifkan. Kelasnya disiapkan dari halaman ini.`}
            >
                <Button asChild className="mt-2">
                    <Link href={students.url()}>Buka data siswa dan kelas</Link>
                </Button>
            </EmptyState>
        );
    }

    const choose = (id: number) => {
        setYearId(id);
        setChoices({});
    };
    const set = (classId: number, change: Partial<Mapping[number]>) =>
        setChoices({
            ...choices,
            [classId]: { ...choices[classId], ...change },
        });
    const options = (grade: number) =>
        (year?.classes ?? []).filter((item) => item.grade === grade);

    return (
        <>
            <Panel>
                <h2 className="text-headline-sm">Buka kenaikan kelas</h2>
                <p className="mt-1 text-sm font-medium text-muted-foreground">
                    Tentukan kelas tujuan tiap kelas {activeYear.name}. Setelah
                    dibuka, wali kelas mendapat notifikasi untuk menandai siswa
                    yang naik, tidak naik, lulus, pindah, atau keluar.
                </p>
                <div className="mt-4 grid gap-2 min-[600px]:max-w-sm">
                    <Label htmlFor="to_year">Tahun ajaran tujuan</Label>
                    <Select
                        id="to_year"
                        value={yearId ?? ''}
                        onChange={(event) => choose(Number(event.target.value))}
                    >
                        {years.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </Select>
                    <InputError message={errors.to_year_id} />
                </div>
            </Panel>

            {year?.classes.length === 0 ? (
                <EmptyState
                    figure="siswa"
                    title={`Tahun ajaran ${year.name} belum punya kelas`}
                    description={`Salin nama dan tingkat kelas dari ${activeYear.name}. Kelas yang berbeda bisa diubah setelah tahun ajaran baru aktif.`}
                >
                    <Button
                        type="button"
                        className="mt-2"
                        disabled={saving}
                        onClick={() =>
                            router.post(copyClasses.url(year.id), {}, busy)
                        }
                    >
                        {saving ? <Spinner /> : <Icon name="school" />}
                        Salin kelas
                    </Button>
                </EmptyState>
            ) : (
                <>
                    <ul className="flex flex-col gap-2">
                        {classes.map((item) => (
                            <li
                                key={item.id}
                                className="grid gap-3 rounded-lg border border-border bg-card p-4 shadow-card min-[840px]:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)_minmax(0,1.3fr)] min-[840px]:items-start"
                            >
                                <div>
                                    <p className="text-label-lg">
                                        Kelas {item.name}
                                    </p>
                                    <p className="text-sm font-medium text-muted-foreground">
                                        {item.students} siswa aktif
                                    </p>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor={`next-${item.id}`}>
                                        {item.grade >= 12
                                            ? 'Siswa yang naik'
                                            : 'Naik ke'}
                                    </Label>
                                    {item.grade >= 12 ? (
                                        <p className="flex min-h-13 items-center rounded-md bg-accent px-4 text-label-md text-primary">
                                            Dinyatakan lulus
                                        </p>
                                    ) : (
                                        <Select
                                            id={`next-${item.id}`}
                                            value={
                                                mapping[item.id]
                                                    ?.next_class_id ?? ''
                                            }
                                            onChange={(event) =>
                                                set(item.id, {
                                                    next_class_id:
                                                        Number(
                                                            event.target.value,
                                                        ) || null,
                                                })
                                            }
                                        >
                                            <option value="">
                                                Pilih kelas
                                            </option>
                                            {options(item.grade + 1).map(
                                                (option) => (
                                                    <option
                                                        key={option.id}
                                                        value={option.id}
                                                    >
                                                        {option.name}
                                                    </option>
                                                ),
                                            )}
                                        </Select>
                                    )}
                                    <InputError
                                        message={
                                            errors[
                                                `mapping.${item.id}.next_class_id`
                                            ]
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor={`repeat-${item.id}`}>
                                        Tidak naik ke
                                    </Label>
                                    <Select
                                        id={`repeat-${item.id}`}
                                        value={
                                            mapping[item.id]?.repeat_class_id ??
                                            ''
                                        }
                                        onChange={(event) =>
                                            set(item.id, {
                                                repeat_class_id:
                                                    Number(
                                                        event.target.value,
                                                    ) || null,
                                            })
                                        }
                                    >
                                        <option value="">
                                            Belum ditentukan
                                        </option>
                                        {options(item.grade).map((option) => (
                                            <option
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.name}
                                            </option>
                                        ))}
                                    </Select>
                                    <InputError
                                        message={
                                            errors[
                                                `mapping.${item.id}.repeat_class_id`
                                            ]
                                        }
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>

                    <Button
                        type="button"
                        className="min-[600px]:self-end"
                        disabled={saving || classes.length === 0}
                        onClick={() =>
                            router.post(
                                openPeriod.url(),
                                { to_year_id: yearId, mapping },
                                busy,
                            )
                        }
                    >
                        {saving ? <Spinner /> : <Icon name="campaign" />}
                        Buka kenaikan kelas
                    </Button>
                </>
            )}
        </>
    );
}

function Progress({
    period,
}: {
    period: { id: number; to_year: string; classes: Row[] };
}) {
    const [confirm, setConfirm] = useState<'process' | 'cancel' | null>(null);
    const [busy, setBusy] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const done = period.classes.filter((row) => row.submitted_at).length;
    const ready = done === period.classes.length;
    const students = period.classes.reduce((sum, row) => sum + row.students, 0);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => {
            setBusy(false);
            setConfirm(null);
        },
    };

    const status = (row: Row) =>
        row.submitted_at ? (
            <Chip tone="hadir" icon="check_circle" label="Terkirim" />
        ) : (
            <Chip tone="perhatian" icon="schedule" label="Menunggu" />
        );
    const summary = (row: Row) =>
        row.submitted_at
            ? [
                  row.staying && `${row.staying} tidak naik`,
                  row.leaving && `${row.leaving} pindah atau keluar`,
              ]
                  .filter(Boolean)
                  .join(', ') ||
              (row.grade >= 12 ? 'Semua lulus' : 'Semua naik')
            : '-';
    const action = (row: Row) =>
        row.submitted_at ? (
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                onClick={() =>
                    router.put(reopen.url(row.id), {}, { preserveScroll: true })
                }
            >
                Buka kembali
            </Button>
        ) : (
            <Button asChild variant="outline" className="min-h-11">
                <Link href={edit.url(row.id)}>
                    {row.homeroom ? 'Isi oleh admin' : 'Isi keputusan'}
                </Link>
            </Button>
        );

    return (
        <>
            <Panel>
                <div className="flex flex-col gap-3 min-[840px]:flex-row min-[840px]:items-center">
                    <div className="flex-1">
                        <h2 className="text-headline-sm">
                            Kenaikan kelas ke tahun ajaran {period.to_year}
                        </h2>
                        <p className="mt-1 text-sm font-medium text-muted-foreground">
                            {done} dari {period.classes.length} kelas sudah
                            dikonfirmasi · {students} siswa
                        </p>
                    </div>
                    <div
                        className="h-2 overflow-hidden rounded-full bg-accent min-[840px]:w-48"
                        role="progressbar"
                        aria-label="Kelas yang sudah dikonfirmasi"
                        aria-valuemin={0}
                        aria-valuemax={period.classes.length}
                        aria-valuenow={done}
                    >
                        <div
                            className="h-full rounded-full bg-primary"
                            style={{
                                width: `${period.classes.length ? (done / period.classes.length) * 100 : 0}%`,
                            }}
                        />
                    </div>
                </div>
            </Panel>

            <ul className="flex flex-col gap-2 min-[840px]:hidden">
                {period.classes.map((row) => (
                    <li
                        key={row.id}
                        className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <p className="text-label-lg">
                                    Kelas {row.class} →{' '}
                                    {row.grade >= 12 ? 'Lulus' : row.next}
                                </p>
                                <p className="text-sm font-medium text-muted-foreground">
                                    {row.homeroom ?? 'Tanpa wali kelas'} ·{' '}
                                    {row.students} siswa
                                </p>
                            </div>
                            {status(row)}
                        </div>
                        {row.submitted_at && (
                            <p className="text-sm font-medium text-muted-foreground">
                                {summary(row)}
                            </p>
                        )}
                        {action(row)}
                    </li>
                ))}
            </ul>
            <Table
                className="hidden min-[840px]:block"
                head={
                    <tr>
                        <th className={TH}>Kelas</th>
                        <th className={TH}>Wali kelas</th>
                        <th className={TH}>Tujuan</th>
                        <th className={TH}>Siswa</th>
                        <th className={TH}>Status</th>
                        <th className={TH}>Ringkasan</th>
                        <th className={cn(TH, 'text-right')}>
                            <span className="sr-only">Aksi</span>
                        </th>
                    </tr>
                }
            >
                {period.classes.map((row) => (
                    <tr key={row.id}>
                        <td className={cn(TD, 'text-base font-medium')}>
                            {row.class}
                        </td>
                        <td className={TD}>
                            {row.homeroom ?? (
                                <span className="text-muted-foreground">
                                    Tanpa wali kelas
                                </span>
                            )}
                        </td>
                        <td className={TD}>
                            {row.grade >= 12 ? 'Lulus' : row.next}
                            {row.repeat && (
                                <span className="block text-sm text-muted-foreground">
                                    Tidak naik: {row.repeat}
                                </span>
                            )}
                        </td>
                        <td className={cn(TD, 'tabular-nums')}>
                            {row.students}
                        </td>
                        <td className={TD}>{status(row)}</td>
                        <td className={cn(TD, 'text-muted-foreground')}>
                            {summary(row)}
                        </td>
                        <td className={cn(TD, 'py-1 text-right')}>
                            {action(row)}
                        </td>
                    </tr>
                ))}
            </Table>

            <InputError message={errors.period} />
            <div className="flex flex-col gap-2 min-[600px]:flex-row min-[600px]:justify-end">
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setConfirm('cancel')}
                >
                    Batalkan kenaikan kelas
                </Button>
                <Button
                    type="button"
                    disabled={!ready || busy}
                    onClick={() => setConfirm('process')}
                >
                    {busy ? <Spinner /> : <Icon name="school" />}
                    Proses kenaikan kelas
                </Button>
            </div>
            {!ready && (
                <p className="text-sm font-medium text-muted-foreground min-[600px]:text-right">
                    Tombol proses aktif setelah semua kelas dikonfirmasi.
                </p>
            )}

            <ConfirmDialog
                open={confirm === 'process'}
                title="Proses kenaikan kelas sekarang?"
                description={`Siswa dipindah ke kelas tujuan, siswa lulus, pindah, dan keluar diarsipkan, lalu tahun ajaran ${period.to_year} menjadi aktif. Unduh dulu rekap per kelas tahun ini di Laporan, karena setelah ini rekap mengikuti kelas baru. Langkah ini tidak bisa dibatalkan.`}
                confirm="Proses"
                onCancel={() => setConfirm(null)}
                onConfirm={() => router.post(processPeriod.url(), {}, options)}
            />
            <ConfirmDialog
                open={confirm === 'cancel'}
                title="Batalkan kenaikan kelas?"
                description="Semua keputusan wali kelas yang sudah dikirim ikut terhapus. Data siswa tidak berubah."
                confirm="Batalkan"
                destructive
                onCancel={() => setConfirm(null)}
                onConfirm={() => router.delete(cancel.url(), options)}
            />
        </>
    );
}
