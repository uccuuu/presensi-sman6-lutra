import { router } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Select } from '@/components/user/form';
import { Chip, EmptyState, Panel } from '@/components/user/ui';
import { decide } from '@/routes/promotions';

export type Decision = 'naik' | 'tidak_naik' | 'lulus' | 'pindah' | 'keluar';

export type Promotion = {
    id: number;
    class: string;
    grade: number;
    to_year: string | null;
    next: string | null;
    repeat: string | null;
    submitted_at: string | null;
};

export type PromotionStudent = {
    id: number;
    name: string;
    nisn: string;
    decision: Decision | null;
    note: string | null;
};

export const DECISION_LABELS: Record<
    Decision,
    [string, 'hadir' | 'perhatian' | 'keterangan' | 'pelanggaran']
> = {
    naik: ['Naik', 'hadir'],
    lulus: ['Lulus', 'hadir'],
    tidak_naik: ['Tidak naik', 'perhatian'],
    pindah: ['Pindah sekolah', 'keterangan'],
    keluar: ['Keluar', 'pelanggaran'],
};

type Entry = { decision: Decision; note: string };

/**
 * Keputusan kenaikan kelas satu kelas (FR-DATA-03), dipakai wali kelas dan admin.
 * Bawaan semua siswa naik (kelas XII: lulus); wali kelas cukup mengubah yang berbeda.
 */
export function PromotionForm({
    promotion,
    students,
}: {
    promotion: Promotion;
    students: PromotionStudent[];
}) {
    const final = promotion.grade >= 12;
    const pass: Decision = final ? 'lulus' : 'naik';
    const options: Decision[] = [pass, 'tidak_naik', 'pindah', 'keluar'];
    const initial = () =>
        Object.fromEntries(
            students.map((student) => [
                student.id,
                {
                    decision: student.decision ?? pass,
                    note: student.note ?? '',
                },
            ]),
        ) as Record<number, Entry>;
    const [entries, setEntries] = useState(initial);
    const [confirming, setConfirming] = useState(false);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const locked = promotion.submitted_at !== null;

    const set = (studentId: number, change: Partial<Entry>) =>
        setEntries({
            ...entries,
            [studentId]: { ...entries[studentId], ...change },
        });
    const counts = options.map(
        (option) =>
            [
                option,
                Object.values(entries).filter(
                    (entry) => entry.decision === option,
                ).length,
            ] as const,
    );
    const allPass = Object.values(entries).every(
        (entry) => entry.decision === pass,
    );

    const submit = () =>
        router.put(
            decide.url(promotion.id),
            {
                decisions: students.map((student) => ({
                    student_id: student.id,
                    decision: entries[student.id].decision,
                    note: entries[student.id].note || null,
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => {
                    setSaving(false);
                    setConfirming(false);
                },
                onError: setErrors,
                onSuccess: () => setErrors({}),
            },
        );

    if (students.length === 0) {
        return (
            <EmptyState
                figure="siswa"
                title="Belum ada siswa aktif"
                description={`Kelas ${promotion.class} tidak punya siswa aktif untuk dikonfirmasi.`}
            />
        );
    }

    return (
        <>
            <Panel>
                <h2 className="text-headline-sm">
                    Kelas {promotion.class} ke tahun ajaran {promotion.to_year}
                </h2>
                <dl className="mt-3 grid gap-2 text-sm font-medium min-[600px]:grid-cols-2">
                    <div className="rounded-md bg-accent p-3">
                        <dt className="text-muted-foreground">
                            {final ? 'Siswa yang lulus' : 'Siswa yang naik'}
                        </dt>
                        <dd className="text-label-lg text-primary">
                            {final
                                ? 'Dinyatakan lulus'
                                : `Masuk Kelas ${promotion.next}`}
                        </dd>
                    </div>
                    <div className="rounded-md bg-accent p-3">
                        <dt className="text-muted-foreground">
                            Siswa yang tidak naik
                        </dt>
                        <dd className="text-label-lg text-primary">
                            {promotion.repeat
                                ? `Masuk Kelas ${promotion.repeat}`
                                : 'Belum ditentukan admin'}
                        </dd>
                    </div>
                </dl>
                <div className="mt-3 flex flex-wrap gap-2">
                    {counts.map(([option, count]) => (
                        <Chip
                            key={option}
                            tone={DECISION_LABELS[option][1]}
                            label={`${DECISION_LABELS[option][0]} ${count}`}
                        />
                    ))}
                </div>
                {locked && (
                    <p className="mt-3 flex items-start gap-2 rounded-md bg-status-hadir p-3 text-sm font-medium text-on-status-hadir">
                        <Icon name="check_circle" className="text-xl" />
                        Terkirim{' '}
                        {format(
                            parseISO(promotion.submitted_at ?? ''),
                            "d MMMM yyyy 'pukul' HH.mm",
                            { locale: id },
                        )}
                        . Bila ada perubahan, minta admin membukanya kembali.
                    </p>
                )}
                {!locked && (
                    <Button
                        type="button"
                        variant="outline"
                        className="mt-3 min-h-12 w-full min-[600px]:w-auto"
                        disabled={allPass}
                        onClick={() =>
                            setEntries(
                                Object.fromEntries(
                                    students.map((student) => [
                                        student.id,
                                        { decision: pass, note: '' },
                                    ]),
                                ),
                            )
                        }
                    >
                        <Icon name="check" />
                        Pilih semua {final ? 'lulus' : 'naik kelas'}
                    </Button>
                )}
            </Panel>

            <ul className="flex flex-col gap-2">
                {students.map((student, i) => {
                    const entry = entries[student.id];

                    return (
                        <li
                            key={student.id}
                            className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card min-[840px]:flex-row min-[840px]:items-start"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-label-lg">
                                    {student.name}
                                </p>
                                <p className="text-sm font-medium text-muted-foreground tabular-nums">
                                    NISN {student.nisn}
                                </p>
                            </div>
                            {locked ? (
                                <div className="flex flex-col items-start gap-1 min-[840px]:items-end">
                                    <Chip
                                        tone={
                                            DECISION_LABELS[entry.decision][1]
                                        }
                                        label={
                                            DECISION_LABELS[entry.decision][0]
                                        }
                                    />
                                    {entry.note && (
                                        <p className="text-sm font-medium text-muted-foreground">
                                            {entry.note}
                                        </p>
                                    )}
                                </div>
                            ) : (
                                <div className="grid gap-2 min-[600px]:grid-cols-2 min-[840px]:w-[28rem]">
                                    <Select
                                        aria-label={`Keputusan untuk ${student.name}`}
                                        value={entry.decision}
                                        onChange={(event) =>
                                            set(student.id, {
                                                decision: event.target
                                                    .value as Decision,
                                            })
                                        }
                                    >
                                        {options.map((option) => (
                                            <option
                                                key={option}
                                                value={option}
                                                disabled={
                                                    option === 'tidak_naik' &&
                                                    !promotion.repeat
                                                }
                                            >
                                                {DECISION_LABELS[option][0]}
                                            </option>
                                        ))}
                                    </Select>
                                    {entry.decision !== pass && (
                                        <Input
                                            aria-label={`Catatan untuk ${student.name}`}
                                            value={entry.note}
                                            maxLength={300}
                                            onChange={(event) =>
                                                set(student.id, {
                                                    note: event.target.value,
                                                })
                                            }
                                            placeholder="Catatan (opsional)"
                                        />
                                    )}
                                    <InputError
                                        message={
                                            errors[`decisions.${i}.decision`] ??
                                            errors[`decisions.${i}.note`]
                                        }
                                        className="min-[600px]:col-span-2"
                                    />
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>

            {!locked && (
                <div className="flex flex-col gap-2">
                    <InputError message={errors.decisions} />
                    <Button
                        type="button"
                        className="min-h-12 min-[600px]:self-end"
                        onClick={() => setConfirming(true)}
                    >
                        <Icon name="check_circle" />
                        Kirim keputusan
                    </Button>
                </div>
            )}

            <ConfirmDialog
                open={confirming}
                title={`Kirim keputusan Kelas ${promotion.class}?`}
                description={`${counts.map(([option, count]) => `${count} ${DECISION_LABELS[option][0].toLowerCase()}`).join(', ')}. Setelah dikirim keputusan terkunci; perubahan hanya bisa setelah admin membukanya kembali.`}
                confirm={saving ? 'Mengirim…' : 'Kirim'}
                onCancel={() => setConfirming(false)}
                onConfirm={submit}
            />
            {saving && <Spinner className="sr-only" />}
        </>
    );
}
