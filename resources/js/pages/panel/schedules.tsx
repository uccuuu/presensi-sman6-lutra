import { Form, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { FileImportDialog } from '@/components/panel/file-import-dialog';
import {
    ConfirmDialog,
    DeleteButton,
    EditButton,
    FormActions,
    TD,
    TH,
    Table,
    Toolbar,
} from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Select } from '@/components/user/form';
import { DAYS, EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import {
    destroy,
    importMethod,
    index,
    store as storeSchedule,
    template,
    update as updateSchedule,
} from '@/routes/panel/schedules';
import { index as students } from '@/routes/panel/students';
import {
    destroy as destroySubject,
    store as storeSubject,
    update as updateSubject,
} from '@/routes/panel/subjects';

type Option = { id: number; name: string };

/** "07:30–08:15", atau kosong bila waktu jam pelajaran belum diisi sekolah. */
const time = (item: Schedule) =>
    item.starts_at ? `${item.starts_at}–${item.ends_at}` : '';
type Schedule = {
    id: number;
    day: number;
    period: number;
    starts_at: string | null;
    ends_at: string | null;
    subject_id: number;
    teacher_id: number;
    subject: string;
    teacher: string;
};

type Effective = { min: string; max: string; default: string };

/** Tanggal perubahan mulai berlaku: rekap KBM sebelum tanggal ini tetap memakai jadwal lama. */
function EffectiveDate({
    id,
    range,
    error,
    onChange,
}: {
    id: string;
    range: Effective;
    error?: string;
    onChange?: (date: string) => void;
}) {
    return (
        <div className="grid gap-2">
            <Field id={id} label="Berlaku mulai" error={error}>
                <Input
                    id={id}
                    name="starts_on"
                    type="date"
                    min={range.min}
                    max={range.max}
                    defaultValue={range.default}
                    onChange={(event) => onChange?.(event.target.value)}
                    required
                />
            </Field>
            <p className="text-sm font-medium text-muted-foreground">
                Rekap KBM sebelum tanggal ini tetap memakai jadwal lama. Kalau
                hanya membetulkan salah isi, pilih tanggal jadwal itu sebenarnya
                mulai.
            </p>
        </div>
    );
}

/** Jadwal pelajaran per kelas (PA-11, FR-DATA-02). */
export default function Schedules({
    year,
    classes,
    classId,
    schedules,
    effective,
    subjects,
    teachers,
}: {
    year: { id: number; name: string } | null;
    classes: Option[];
    classId: number | null;
    schedules: Schedule[];
    /** Batas dan bawaan tanggal mulai berlaku. */
    effective: Effective;
    subjects: Option[];
    teachers: Option[];
}) {
    const today = new Date().getDay();
    const [day, setDay] = useState(today >= 1 && today <= 6 ? today : 1);
    const [editing, setEditing] = useState<Schedule | 'new' | null>(null);
    const current = editing === 'new' ? null : editing;
    const [subjectsOpen, setSubjectsOpen] = useState(false);
    const [subject, setSubject] = useState<Option | null>(null); // yang sedang diubah namanya
    const [removingSubject, setRemovingSubject] = useState<Option | null>(null);
    const [importing, setImporting] = useState(false);
    const [removing, setRemoving] = useState<Schedule | null>(null);
    const [removeFrom, setRemoveFrom] = useState(effective.default);
    const [removeError, setRemoveError] = useState<string>();
    const askRemove = (item: Schedule) => {
        setRemoveFrom(effective.default);
        setRemoveError(undefined);
        setRemoving(item);
    };
    const className = classes.find((item) => item.id === classId)?.name;
    const rows = schedules.filter((item) => item.day === day);

    if (!year || classId === null) {
        return (
            <UserLayout title="Jadwal pelajaran" panel>
                <EmptyState
                    title="Belum ada kelas"
                    description="Buat tahun ajaran aktif dan kelasnya terlebih dulu di Data siswa dan kelas."
                >
                    <Button asChild className="mt-2">
                        <Link href={students.url()}>
                            Buka data siswa dan kelas
                        </Link>
                    </Button>
                </EmptyState>
            </UserLayout>
        );
    }

    return (
        <UserLayout title="Jadwal pelajaran" panel>
            <p className="-mt-2 text-sm font-medium text-muted-foreground">
                Tahun ajaran {year.name}
            </p>

            <Panel>
                <div className="flex flex-col gap-3 min-[840px]:flex-row min-[840px]:items-center">
                    <div className="flex flex-1 items-center gap-3">
                        <Label htmlFor="kelas">Kelas</Label>
                        <Select
                            id="kelas"
                            value={classId}
                            onChange={(event) =>
                                router.get(
                                    index.url(),
                                    { kelas: event.target.value },
                                    { preserveState: true, replace: true },
                                )
                            }
                            className="min-[600px]:w-56"
                        >
                            {classes.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <Toolbar>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setSubjectsOpen(true)}
                        >
                            <Icon name="menu_book" />
                            Mata pelajaran
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setImporting(true)}
                        >
                            <Icon name="upload_file" />
                            Impor jadwal
                        </Button>
                        <Button type="button" onClick={() => setEditing('new')}>
                            <Icon name="add" />
                            Tambah jadwal
                        </Button>
                    </Toolbar>
                </div>
            </Panel>

            <div
                role="tablist"
                aria-label="Hari"
                className="flex [scrollbar-width:none] gap-1 overflow-x-auto rounded-md bg-card p-1 shadow-card min-[600px]:grid min-[600px]:grid-cols-6 [&::-webkit-scrollbar]:hidden"
            >
                {DAYS.map((label, i) => (
                    <button
                        key={label}
                        type="button"
                        role="tab"
                        aria-selected={day === i + 1}
                        onClick={() => setDay(i + 1)}
                        className={cn(
                            'min-h-12 shrink-0 cursor-pointer rounded-sm px-4 text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            day === i + 1
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {label}
                    </button>
                ))}
            </div>

            {rows.length === 0 ? (
                <EmptyState
                    title={`Belum ada jadwal di hari ${DAYS[day - 1]}`}
                    description={`Tambahkan jam pelajaran untuk kelas ${className} agar guru dan siswa dapat melihat jadwal harian.`}
                >
                    <Button
                        type="button"
                        className="mt-2"
                        onClick={() => setEditing('new')}
                    >
                        <Icon name="add" />
                        Tambah jadwal
                    </Button>
                </EmptyState>
            ) : (
                <>
                    <ul className="flex flex-col gap-2 min-[600px]:hidden">
                        {rows.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                            >
                                <span className="inline-flex size-12 shrink-0 items-center justify-center rounded-md bg-accent text-label-lg text-primary tabular-nums">
                                    {item.period}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-label-lg">
                                        {item.subject}
                                    </p>
                                    <p className="truncate text-sm font-medium text-muted-foreground">
                                        {[time(item), item.teacher]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </div>
                                <EditButton
                                    label={`Ubah jam ke-${item.period}`}
                                    onClick={() => setEditing(item)}
                                />
                                <DeleteButton
                                    label={`Hapus jam ke-${item.period}`}
                                    onClick={() => askRemove(item)}
                                />
                            </li>
                        ))}
                    </ul>
                    <Table
                        className="hidden min-[600px]:block"
                        head={
                            <tr>
                                <th className={TH}>Jam ke</th>
                                <th className={TH}>Waktu</th>
                                <th className={TH}>Mata pelajaran</th>
                                <th className={TH}>Guru</th>
                                <th className={cn(TH, 'text-right')}>
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        }
                    >
                        {rows.map((item) => (
                            <tr key={item.id}>
                                <td className={cn(TD, 'tabular-nums')}>
                                    {item.period}
                                </td>
                                <td
                                    className={cn(
                                        TD,
                                        'whitespace-nowrap text-muted-foreground tabular-nums',
                                    )}
                                >
                                    {time(item) || '-'}
                                </td>
                                <td className={cn(TD, 'text-base font-medium')}>
                                    {item.subject}
                                </td>
                                <td className={TD}>{item.teacher}</td>
                                <td
                                    className={cn(
                                        TD,
                                        'py-1 text-right whitespace-nowrap',
                                    )}
                                >
                                    <EditButton
                                        label={`Ubah jam ke-${item.period}`}
                                        onClick={() => setEditing(item)}
                                    />
                                    <DeleteButton
                                        label={`Hapus jam ke-${item.period}`}
                                        onClick={() => askRemove(item)}
                                    />
                                </td>
                            </tr>
                        ))}
                    </Table>
                </>
            )}

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
                    <DialogTitle>
                        {current ? 'Ubah jadwal' : 'Tambah jadwal'}
                    </DialogTitle>
                    <DialogDescription>Kelas {className}</DialogDescription>
                    <Form
                        {...(current
                            ? updateSchedule.form(current.id)
                            : storeSchedule.form(classId))}
                        options={{ preserveScroll: true, preserveState: true }}
                        onSuccess={() => setEditing(null)}
                        className="flex flex-col gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid grid-cols-2 gap-3">
                                    <Field
                                        id="day"
                                        label="Hari"
                                        error={errors.day}
                                    >
                                        <Select
                                            id="day"
                                            name="day"
                                            defaultValue={current?.day ?? day}
                                        >
                                            {DAYS.map((label, i) => (
                                                <option
                                                    key={label}
                                                    value={i + 1}
                                                >
                                                    {label}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                    <Field
                                        id="period"
                                        label="Jam ke"
                                        error={errors.period}
                                    >
                                        <Input
                                            id="period"
                                            name="period"
                                            type="number"
                                            min={1}
                                            max={15}
                                            required
                                            defaultValue={
                                                current
                                                    ? current.period
                                                    : rows.length
                                                      ? Math.min(
                                                            15,
                                                            Math.max(
                                                                ...rows.map(
                                                                    (item) =>
                                                                        item.period,
                                                                ),
                                                            ) + 1,
                                                        )
                                                      : 1
                                            }
                                            aria-invalid={!!errors.period}
                                        />
                                    </Field>
                                    <Field
                                        id="starts_at"
                                        label="Jam mulai (opsional)"
                                        error={errors.starts_at}
                                    >
                                        <Input
                                            id="starts_at"
                                            name="starts_at"
                                            type="time"
                                            defaultValue={
                                                (current
                                                    ? current.starts_at
                                                    : rows.at(-1)?.ends_at) ??
                                                ''
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="ends_at"
                                        label="Jam selesai (opsional)"
                                        error={errors.ends_at}
                                    >
                                        <Input
                                            id="ends_at"
                                            name="ends_at"
                                            type="time"
                                            defaultValue={
                                                current?.ends_at ?? ''
                                            }
                                        />
                                    </Field>
                                </div>
                                <Field
                                    id="subject_id"
                                    label="Mata pelajaran"
                                    error={errors.subject_id}
                                >
                                    <Select
                                        id="subject_id"
                                        name="subject_id"
                                        required
                                        defaultValue={current?.subject_id ?? ''}
                                    >
                                        <option value="" disabled>
                                            {subjects.length
                                                ? 'Pilih mata pelajaran'
                                                : 'Tambah mata pelajaran dulu'}
                                        </option>
                                        {subjects.map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                <Field
                                    id="teacher_id"
                                    label="Guru"
                                    error={errors.teacher_id}
                                >
                                    <Select
                                        id="teacher_id"
                                        name="teacher_id"
                                        required
                                        defaultValue={current?.teacher_id ?? ''}
                                    >
                                        <option value="" disabled>
                                            Pilih guru
                                        </option>
                                        {teachers.map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                <EffectiveDate
                                    id="starts_on"
                                    range={effective}
                                    error={errors.starts_on}
                                />
                                <FormActions
                                    processing={processing}
                                    onCancel={() => setEditing(null)}
                                />
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <Dialog open={subjectsOpen} onOpenChange={setSubjectsOpen}>
                <DialogContent>
                    <DialogTitle>Daftar mata pelajaran</DialogTitle>
                    <DialogDescription>
                        Mata pelajaran dipakai bersama oleh semua kelas.
                    </DialogDescription>
                    {subjects.length > 0 ? (
                        <ul className="flex max-h-72 flex-col divide-y divide-border overflow-y-auto rounded-md border border-border">
                            {subjects.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center gap-1 py-1 pr-1 pl-4"
                                >
                                    <span className="min-w-0 flex-1 text-base font-medium">
                                        {item.name}
                                    </span>
                                    <EditButton
                                        label={`Ubah ${item.name}`}
                                        onClick={() => setSubject(item)}
                                    />
                                    <DeleteButton
                                        label={`Hapus ${item.name}`}
                                        onClick={() => setRemovingSubject(item)}
                                    />
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm font-medium text-muted-foreground">
                            Belum ada mata pelajaran.
                        </p>
                    )}
                    <Form
                        key={subject?.id ?? 'new'}
                        {...(subject
                            ? updateSubject.form(subject.id)
                            : storeSubject.form())}
                        options={{ preserveScroll: true, preserveState: true }}
                        onSuccess={() => setSubject(null)}
                        resetOnSuccess
                        className="flex flex-col gap-2"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Label htmlFor="subject_name">
                                    {subject
                                        ? `Ubah nama ${subject.name}`
                                        : 'Tambah mata pelajaran'}
                                </Label>
                                <div className="flex gap-2">
                                    <Input
                                        id="subject_name"
                                        name="name"
                                        maxLength={100}
                                        required
                                        defaultValue={subject?.name}
                                        placeholder="Contoh: Biologi"
                                    />
                                    <Button
                                        disabled={processing}
                                        className="shrink-0"
                                    >
                                        {processing ? (
                                            <Spinner />
                                        ) : (
                                            <Icon
                                                name={subject ? 'check' : 'add'}
                                            />
                                        )}
                                        {subject ? 'Simpan' : 'Tambah'}
                                    </Button>
                                </div>
                                <InputError message={errors.name} />
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <FileImportDialog
                open={importing}
                onClose={() => setImporting(false)}
                title="Impor jadwal pelajaran"
                description="Unggah berkas jadwal dari Waka Kurikulum apa adanya (sheet DESIGN, SUSUN, dan JAM MASUK). Kode guru, kelas dan wali kelas, mapel, jadwal, dan jam pelajaran ikut terisi. Jadwal kelas yang ada di berkas diganti seluruhnya."
                templateUrl={template.url()}
                templateLabel="Unduh jadwal (format Waka)"
                form={importMethod.form()}
                fileLabel="Pilih berkas jadwal dari Waka"
                accept=".xlsx"
                hint=".xlsx, paling besar 5 MB"
            >
                {(errors) => (
                    <EffectiveDate
                        id="import_starts_on"
                        range={effective}
                        error={errors.starts_on}
                    />
                )}
            </FileImportDialog>

            <ConfirmDialog
                open={removingSubject !== null}
                title={`Hapus mata pelajaran ${removingSubject?.name ?? ''}?`}
                description="Mata pelajaran yang masih ada di jadwal tidak bisa dihapus."
                confirm="Hapus"
                destructive
                onCancel={() => setRemovingSubject(null)}
                onConfirm={() =>
                    removingSubject &&
                    router.delete(destroySubject.url(removingSubject.id), {
                        preserveScroll: true,
                        preserveState: true,
                        onFinish: () => setRemovingSubject(null),
                    })
                }
            />

            <ConfirmDialog
                open={removingSubject !== null}
                title={`Hapus mata pelajaran ${removingSubject?.name ?? ''}?`}
                description="Mata pelajaran yang masih ada di jadwal tidak bisa dihapus."
                confirm="Hapus"
                destructive
                onCancel={() => setRemovingSubject(null)}
                onConfirm={() =>
                    removingSubject &&
                    router.delete(destroySubject.url(removingSubject.id), {
                        preserveScroll: true,
                        preserveState: true,
                        onFinish: () => setRemovingSubject(null),
                    })
                }
            />

            <ConfirmDialog
                open={removing !== null}
                title={`Hapus jam ke-${removing?.period ?? ''} hari ${DAYS[(removing?.day ?? 1) - 1]}?`}
                description={`${removing?.subject ?? ''} bersama ${removing?.teacher ?? ''} dihapus dari jadwal kelas ${className}.`}
                confirm="Hapus"
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() =>
                    removing &&
                    router.delete(destroy.url(removing.id), {
                        data: { starts_on: removeFrom },
                        preserveScroll: true,
                        preserveState: true,
                        onSuccess: () => setRemoving(null),
                        onError: (errors) => setRemoveError(errors.starts_on),
                    })
                }
            >
                <EffectiveDate
                    id="remove_starts_on"
                    range={effective}
                    error={removeError}
                    onChange={setRemoveFrom}
                />
            </ConfirmDialog>
        </UserLayout>
    );
}
