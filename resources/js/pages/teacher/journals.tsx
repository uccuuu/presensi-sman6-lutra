import { Form, router } from '@inertiajs/react';
import { getISODay, parseISO } from 'date-fns';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import {
    ConfirmDialog,
    DeleteButton,
    EditButton,
    FormActions,
} from '@/components/panel/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Select, Textarea } from '@/components/user/form';
import { EmptyState, Panel, longDate, shortDate } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { destroy, store, update } from '@/routes/journals';

type Journal = {
    id: number;
    date: string;
    period: number;
    school_class_id: number;
    class: string;
    subject: string | null;
    material: string;
    notes: string | null;
    /** Guru yang digantikan, bila jurnal ini diisi sebagai pengganti. */
    replacing: string | null;
    editable: boolean;
};
/** Kelas guru lain yang digantikan pada satu tanggal. */
type Substitution = {
    id: number;
    date: string;
    class_id: number;
    class: string;
    subject: string;
    absent: string;
    periods: { period: number; journal: boolean }[];
};

type Props = {
    classes: { id: number; name: string }[];
    lessons: { school_class_id: number; day: number; period: number }[];
    journals: Journal[];
    substitutions: Substitution[];
    prefill: {
        school_class_id: number | null;
        period: number | null;
        substitution: number | null;
    };
    /** Tanggal mengajar paling lama yang jurnalnya masih bisa diisi. */
    oldest: string;
    today: string;
};

/** Jurnal mengajar per pertemuan, tanpa persetujuan (PU-11, FR-JRN-01). */
export default function Journals({
    classes,
    lessons,
    journals,
    substitutions,
    prefill,
    oldest,
    today,
}: Props) {
    // Dibuka dari jam pelajaran di Beranda yang jurnalnya sudah ada: langsung ke mode ubah.
    const [editing, setEditing] = useState<Journal | null>(
        () =>
            journals.find(
                (j) =>
                    j.date === today &&
                    j.school_class_id === prefill.school_class_id &&
                    j.period === prefill.period,
            ) ?? null,
    );
    const [removing, setRemoving] = useState<Journal | null>(null);
    const [replacingId, setReplacingId] = useState(
        editing ? null : prefill.substitution,
    );
    const replacing =
        substitutions.find(
            (row) => row.id === replacingId && row.date <= today,
        ) ?? null;
    // Yang jurnalnya sudah lengkap cukup terlihat di daftar jurnal.
    const pending = substitutions.filter((row) =>
        row.periods.some((lesson) => !lesson.journal),
    );
    const openForm = (journal: Journal | null, row: number | null) => {
        setEditing(journal);
        setReplacingId(row);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    return (
        <UserLayout title="Jurnal mengajar">
            {!replacing && pending.length > 0 && (
                <section className="flex flex-col gap-2">
                    <h2 className="text-headline-sm">Menggantikan guru lain</h2>
                    <ul className="grid grid-cols-1 gap-2 lg:grid-cols-2">
                        {pending.map((row) => (
                            <SubstitutionCard
                                key={row.id}
                                row={row}
                                today={today}
                                onFill={() => openForm(null, row.id)}
                            />
                        ))}
                    </ul>
                </section>
            )}
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start">
                <Panel
                    title={
                        editing
                            ? 'Ubah jurnal'
                            : replacing
                              ? 'Isi jurnal pengganti'
                              : 'Isi jurnal'
                    }
                >
                    {replacing || editing?.replacing ? (
                        <SubstituteForm
                            key={`${editing?.id ?? 'baru'}-${replacing?.id ?? ''}-${replacing?.periods.filter((lesson) => lesson.journal).length ?? 0}`}
                            journal={editing}
                            row={replacing}
                            period={prefill.period}
                            onDone={() => {
                                setEditing(null);
                                setReplacingId(null);
                            }}
                        />
                    ) : classes.length === 0 ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            Anda belum punya jadwal mengajar di tahun ajaran
                            aktif.
                        </p>
                    ) : (
                        <JournalForm
                            key={editing?.id ?? 'new'}
                            journal={editing}
                            classes={classes}
                            lessons={lessons}
                            prefill={prefill}
                            oldest={oldest}
                            today={today}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </Panel>

                <section className="flex flex-col gap-2">
                    <h2 className="text-headline-sm">Jurnal terbaru</h2>
                    <p className="text-sm font-medium text-muted-foreground">
                        Jurnal bisa diisi dan diubah sampai 3 hari sesudah
                        mengajar.
                    </p>
                    {journals.length === 0 ? (
                        <EmptyState title="Belum ada jurnal" />
                    ) : (
                        journals.map((j) => (
                            <article
                                key={j.id}
                                className="rounded-lg border border-border bg-card p-4 shadow-card"
                            >
                                <div className="flex items-start gap-1">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-label-lg">
                                            {j.class} · Jam ke-{j.period}
                                        </p>
                                        <p className="text-sm font-medium text-muted-foreground">
                                            {[shortDate(j.date), j.subject]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                        {j.replacing && (
                                            <p className="text-sm font-medium text-primary">
                                                Menggantikan {j.replacing}
                                            </p>
                                        )}
                                    </div>
                                    {j.editable && (
                                        <div className="-mt-3 -mr-3 flex shrink-0">
                                            <EditButton
                                                label={`Ubah jurnal ${j.class} jam ke-${j.period}`}
                                                onClick={() =>
                                                    openForm(j, null)
                                                }
                                            />
                                            <DeleteButton
                                                label={`Hapus jurnal ${j.class} jam ke-${j.period}`}
                                                onClick={() => setRemoving(j)}
                                            />
                                        </div>
                                    )}
                                </div>
                                <p className="mt-1 text-base whitespace-pre-line">
                                    {j.material}
                                </p>
                                {j.notes && (
                                    <p className="mt-1 text-sm font-medium whitespace-pre-line text-muted-foreground">
                                        {j.notes}
                                    </p>
                                )}
                            </article>
                        ))
                    )}
                </section>
            </div>

            <ConfirmDialog
                open={removing !== null}
                title={`Hapus jurnal ${removing?.class ?? ''} jam ke-${removing?.period ?? ''}?`}
                description="Jam pelajaran ini kembali terhitung belum diisi di rekap kehadiran mengajar."
                confirm="Hapus"
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() =>
                    removing &&
                    router.delete(destroy.url(removing.id), {
                        preserveScroll: true,
                        onFinish: () => {
                            setRemoving(null);
                            setEditing(null);
                        },
                    })
                }
            />
        </UserLayout>
    );
}

function JournalForm({
    journal,
    classes,
    lessons,
    prefill,
    oldest,
    today,
    onDone,
}: Omit<Props, 'journals' | 'substitutions'> & {
    journal: Journal | null;
    onDone: () => void;
}) {
    const [date, setDate] = useState(journal?.date ?? today);
    const [period, setPeriod] = useState(
        String(journal?.period ?? prefill.period ?? ''),
    );
    const [classId, setClassId] = useState(
        String(journal?.school_class_id ?? prefill.school_class_id ?? ''),
    );
    // Rekap kehadiran mengajar hanya menghitung jurnal yang cocok dengan jadwal; salah ketik jam membuat guru terhitung alpa.
    const unscheduled =
        date !== '' &&
        period !== '' &&
        classId !== '' &&
        !lessons.some(
            (lesson) =>
                lesson.school_class_id === Number(classId) &&
                lesson.period === Number(period) &&
                lesson.day === getISODay(parseISO(date)),
        );

    return (
        <Form
            {...(journal ? update.form(journal.id) : store.form())}
            options={{ preserveScroll: true }}
            resetOnSuccess={['material', 'notes']}
            onSuccess={onDone}
            className="flex flex-col gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2">
                        <Field id="date" label="Tanggal" error={errors.date}>
                            <Input
                                id="date"
                                name="date"
                                type="date"
                                min={oldest}
                                max={today}
                                value={date}
                                onChange={(event) =>
                                    setDate(event.target.value)
                                }
                                required
                            />
                        </Field>
                        <Field
                            id="period"
                            label="Jam ke-"
                            error={errors.period}
                        >
                            <Input
                                id="period"
                                name="period"
                                type="number"
                                min={1}
                                max={15}
                                value={period}
                                onChange={(event) =>
                                    setPeriod(event.target.value)
                                }
                                placeholder="1"
                                required
                            />
                        </Field>
                    </div>
                    <Field
                        id="school_class_id"
                        label="Kelas"
                        error={errors.school_class_id}
                    >
                        <Select
                            id="school_class_id"
                            name="school_class_id"
                            value={classId}
                            onChange={(event) => setClassId(event.target.value)}
                            required
                        >
                            <option value="" disabled>
                                Pilih kelas
                            </option>
                            {classes.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    {unscheduled && (
                        <p
                            role="status"
                            className="rounded-md bg-status-perhatian px-3 py-2 text-sm font-medium text-on-status-perhatian"
                        >
                            Tidak ada di jadwal Anda pada hari itu, jadi tidak
                            dihitung di rekap kehadiran mengajar. Periksa
                            tanggal, jam, dan kelasnya.
                        </p>
                    )}
                    <ContentFields journal={journal} errors={errors} />
                    {journal ? (
                        <FormActions
                            processing={processing}
                            onCancel={onDone}
                        />
                    ) : (
                        <Button disabled={processing} className="w-full">
                            {processing ? <Spinner /> : <Icon name="check" />}
                            Simpan jurnal
                        </Button>
                    )}
                </>
            )}
        </Form>
    );
}

function ContentFields({
    journal,
    errors,
}: {
    journal: Journal | null;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <Field id="material" label="Materi" error={errors.material}>
                <Textarea
                    id="material"
                    name="material"
                    rows={3}
                    maxLength={2000}
                    defaultValue={journal?.material}
                    placeholder="Tuliskan pokok bahasan"
                    required
                />
            </Field>
            <Field id="notes" label="Catatan (opsional)" error={errors.notes}>
                <Textarea
                    id="notes"
                    name="notes"
                    rows={3}
                    maxLength={2000}
                    defaultValue={journal?.notes ?? ''}
                />
            </Field>
        </>
    );
}

/** Kelas yang harus digantikan; jurnalnya dibuka mulai hari itu. */
function SubstitutionCard({
    row,
    today,
    onFill,
}: {
    row: Substitution;
    today: string;
    onFill: () => void;
}) {
    return (
        <li className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card">
            <div>
                <p className="text-label-lg">
                    {row.class}
                    {row.subject && ` · ${row.subject}`}
                </p>
                <p className="text-sm font-medium text-muted-foreground">
                    {longDate(row.date)} · Jam ke-
                    {row.periods.map((lesson) => lesson.period).join(', ')}
                </p>
                <p className="text-sm font-medium text-primary">
                    Menggantikan {row.absent}
                </p>
            </div>
            {row.date <= today ? (
                <Button type="button" size="sm" onClick={onFill}>
                    Konfirmasi dan isi jurnal
                </Button>
            ) : (
                <p className="text-sm font-medium text-muted-foreground">
                    Jurnal bisa diisi mulai hari itu.
                </p>
            )}
        </li>
    );
}

/** Jurnal guru pengganti (FR-JRN-04): kelas dan tanggalnya tetap, dan pengganti membenarkan bahwa ia mengajar. */
function SubstituteForm({
    journal,
    row,
    period,
    onDone,
}: {
    journal: Journal | null;
    row: Substitution | null;
    period: number | null;
    onDone: () => void;
}) {
    const open = row?.periods.filter((lesson) => !lesson.journal) ?? [];
    const absent = row?.absent ?? journal?.replacing;

    return (
        <Form
            {...(journal ? update.form(journal.id) : store.form())}
            options={{ preserveScroll: true }}
            // Jam berikutnya di kelas yang sama langsung bisa diisi.
            onSuccess={() => open.length <= 1 && onDone()}
            className="flex flex-col gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="rounded-md bg-accent px-3 py-2">
                        <p className="text-label-lg">Menggantikan {absent}</p>
                        <p className="text-sm font-medium text-muted-foreground">
                            {row
                                ? [row.class, row.subject, longDate(row.date)]
                                      .filter(Boolean)
                                      .join(' · ')
                                : journal &&
                                  `${journal.class} · ${longDate(journal.date)} · Jam ke-${journal.period}`}
                        </p>
                    </div>
                    {row && (
                        <>
                            <input
                                type="hidden"
                                name="substitution_id"
                                value={row.id}
                            />
                            <Field
                                id="period"
                                label="Jam ke-"
                                error={errors.period}
                            >
                                <Select
                                    id="period"
                                    name="period"
                                    defaultValue={
                                        open.some(
                                            (lesson) =>
                                                lesson.period === period,
                                        )
                                            ? (period ?? undefined)
                                            : open[0]?.period
                                    }
                                    required
                                >
                                    {open.map((lesson) => (
                                        <option
                                            key={lesson.period}
                                            value={lesson.period}
                                        >
                                            {lesson.period}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                        </>
                    )}
                    <ContentFields journal={journal} errors={errors} />
                    {row && (
                        <div>
                            <label className="flex min-h-12 cursor-pointer items-center gap-3 text-base">
                                <input
                                    type="checkbox"
                                    name="confirmed"
                                    value="1"
                                    required
                                    className="size-5 shrink-0 accent-primary"
                                />
                                <span>
                                    Ya, saya mengajar kelas ini menggantikan{' '}
                                    {absent}
                                </span>
                            </label>
                            <InputError message={errors.confirmed} />
                        </div>
                    )}
                    <FormActions
                        processing={processing}
                        onCancel={onDone}
                        label={journal ? 'Simpan' : 'Simpan jurnal'}
                    />
                </>
            )}
        </Form>
    );
}
