import { Form, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { ConfirmDialog, Table, TD, TH } from '@/components/panel/ui';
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
import { EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import {
    destroy,
    index,
    store as storeSchedule,
} from '@/routes/panel/schedules';
import { index as students } from '@/routes/panel/students';
import { store as storeSubject } from '@/routes/panel/subjects';

type Option = { id: number; name: string };
type Schedule = {
    id: number;
    day: number;
    period: number;
    starts_at: string;
    ends_at: string;
    subject: string;
    teacher: string;
};

const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const time = (value: string) => value.replace(':', '.');

/** Jadwal pelajaran per kelas (PA-11, FR-DATA-02). */
export default function Schedules({
    year,
    classes,
    classId,
    schedules,
    subjects,
    teachers,
}: {
    year: { id: number; name: string } | null;
    classes: Option[];
    classId: number | null;
    schedules: Schedule[];
    subjects: Option[];
    teachers: Option[];
}) {
    const today = new Date().getDay();
    const [day, setDay] = useState(today >= 1 && today <= 6 ? today : 1);
    const [adding, setAdding] = useState(false);
    const [subjectsOpen, setSubjectsOpen] = useState(false);
    const [removing, setRemoving] = useState<Schedule | null>(null);
    const className = classes.find((item) => item.id === classId)?.name;
    const rows = schedules.filter((item) => item.day === day);

    if (!year || classId === null) {
        return (
            <UserLayout title="Jadwal pelajaran" panel>
                <EmptyState
                    title="Belum ada kelas"
                    description="Buat tahun ajaran aktif dan kelasnya terlebih dulu di Data siswa dan kelas."
                >
                    <Button asChild className="mt-2 min-h-12">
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
                    <div className="grid grid-cols-2 gap-3 min-[600px]:flex">
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-12"
                            onClick={() => setSubjectsOpen(true)}
                        >
                            <Icon name="menu_book" />
                            Mata pelajaran
                        </Button>
                        <Button
                            type="button"
                            className="min-h-12"
                            onClick={() => setAdding(true)}
                        >
                            <Icon name="add" />
                            Tambah jadwal
                        </Button>
                    </div>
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
                        className="mt-2 min-h-12"
                        onClick={() => setAdding(true)}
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
                                        {time(item.starts_at)}–
                                        {time(item.ends_at)} · {item.teacher}
                                    </p>
                                </div>
                                <DeleteButton
                                    label={`Hapus jam ke-${item.period}`}
                                    onClick={() => setRemoving(item)}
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
                                    {time(item.starts_at)}–{time(item.ends_at)}
                                </td>
                                <td className={cn(TD, 'text-base font-medium')}>
                                    {item.subject}
                                </td>
                                <td className={TD}>{item.teacher}</td>
                                <td className={cn(TD, 'py-1 text-right')}>
                                    <DeleteButton
                                        label={`Hapus jam ke-${item.period}`}
                                        onClick={() => setRemoving(item)}
                                    />
                                </td>
                            </tr>
                        ))}
                    </Table>
                </>
            )}

            <Dialog open={adding} onOpenChange={setAdding}>
                <DialogContent>
                    <DialogTitle>Tambah jadwal</DialogTitle>
                    <DialogDescription>Kelas {className}</DialogDescription>
                    <Form
                        {...storeSchedule.form(classId)}
                        options={{ preserveScroll: true, preserveState: true }}
                        onSuccess={() => setAdding(false)}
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
                                            defaultValue={day}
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
                                                rows.length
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
                                        label="Jam mulai"
                                        error={errors.starts_at}
                                    >
                                        <Input
                                            id="starts_at"
                                            name="starts_at"
                                            type="time"
                                            required
                                            defaultValue={
                                                rows.at(-1)?.ends_at ?? '07:30'
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="ends_at"
                                        label="Jam selesai"
                                        error={errors.ends_at}
                                    >
                                        <Input
                                            id="ends_at"
                                            name="ends_at"
                                            type="time"
                                            required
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
                                        defaultValue=""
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
                                        defaultValue=""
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
                                <div className="grid grid-cols-2 gap-3">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-12"
                                        onClick={() => setAdding(false)}
                                    >
                                        Batal
                                    </Button>
                                    <Button
                                        disabled={processing}
                                        className="min-h-12"
                                    >
                                        {processing && <Spinner />}
                                        Simpan
                                    </Button>
                                </div>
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
                        <ul className="flex max-h-64 flex-col divide-y divide-border overflow-y-auto rounded-md border border-border">
                            {subjects.map((item) => (
                                <li
                                    key={item.id}
                                    className="px-4 py-3 text-base font-medium"
                                >
                                    {item.name}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm font-medium text-muted-foreground">
                            Belum ada mata pelajaran.
                        </p>
                    )}
                    <Form
                        {...storeSubject.form()}
                        options={{ preserveScroll: true, preserveState: true }}
                        resetOnSuccess
                        className="flex flex-col gap-2"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Label htmlFor="subject_name">
                                    Tambah mata pelajaran
                                </Label>
                                <div className="flex gap-2">
                                    <Input
                                        id="subject_name"
                                        name="name"
                                        maxLength={100}
                                        required
                                        placeholder="Contoh: Biologi"
                                    />
                                    <Button
                                        disabled={processing}
                                        className="min-h-12 shrink-0"
                                    >
                                        {processing ? (
                                            <Spinner />
                                        ) : (
                                            <Icon name="add" />
                                        )}
                                        Tambah
                                    </Button>
                                </div>
                                <InputError message={errors.name} />
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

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
                        preserveScroll: true,
                        onFinish: () => setRemoving(null),
                    })
                }
            />
        </UserLayout>
    );
}

function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

function DeleteButton({
    label,
    onClick,
}: {
    label: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-label={label}
            className="inline-flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-md text-destructive hover:bg-destructive/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <Icon name="delete" />
        </button>
    );
}
