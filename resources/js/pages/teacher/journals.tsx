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
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Select, Textarea } from '@/components/user/form';
import { EmptyState, Panel, shortDate } from '@/components/user/ui';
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
};

type Props = {
    classes: { id: number; name: string }[];
    lessons: { school_class_id: number; day: number; period: number }[];
    journals: Journal[];
    prefill: { school_class_id: number | null; period: number | null };
    today: string;
};

/** Jurnal mengajar per pertemuan, tanpa persetujuan (PU-11, FR-JRN-01). */
export default function Journals({
    classes,
    lessons,
    journals,
    prefill,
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

    return (
        <UserLayout title="Jurnal mengajar">
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start">
                <Panel title={editing ? 'Ubah jurnal' : 'Isi jurnal'}>
                    {classes.length === 0 ? (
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
                            today={today}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </Panel>

                <section className="flex flex-col gap-2">
                    <h2 className="text-headline-sm">Jurnal minggu ini</h2>
                    {journals.length === 0 ? (
                        <EmptyState title="Belum ada jurnal minggu ini" />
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
                                    </div>
                                    <div className="-mt-3 -mr-3 flex shrink-0">
                                        <EditButton
                                            label={`Ubah jurnal ${j.class} jam ke-${j.period}`}
                                            onClick={() => {
                                                setEditing(j);
                                                window.scrollTo({
                                                    top: 0,
                                                    behavior: 'smooth',
                                                });
                                            }}
                                        />
                                        <DeleteButton
                                            label={`Hapus jurnal ${j.class} jam ke-${j.period}`}
                                            onClick={() => setRemoving(j)}
                                        />
                                    </div>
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
    today,
    onDone,
}: Omit<Props, 'journals'> & { journal: Journal | null; onDone: () => void }) {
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
                    <Field
                        id="notes"
                        label="Catatan (opsional)"
                        error={errors.notes}
                    >
                        <Textarea
                            id="notes"
                            name="notes"
                            rows={3}
                            maxLength={2000}
                            defaultValue={journal?.notes ?? ''}
                        />
                    </Field>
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
