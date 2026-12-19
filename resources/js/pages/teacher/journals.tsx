import { Form } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Select, Textarea } from '@/components/user/form';
import { EmptyState, Panel, shortDate } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { store } from '@/routes/journals';

type Journal = {
    id: number;
    date: string;
    period: number;
    class: string;
    subject: string | null;
    material: string;
    notes: string | null;
};

type Props = {
    classes: { id: number; name: string }[];
    journals: Journal[];
    prefill: { school_class_id: number | null; period: number | null };
    today: string;
};

/** Jurnal mengajar per pertemuan, tanpa persetujuan (PU-11, FR-JRN-01). */
export default function Journals({ classes, journals, prefill, today }: Props) {
    return (
        <UserLayout title="Jurnal mengajar">
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start">
                <Panel title="Isi jurnal">
                    {classes.length === 0 ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            Anda belum punya jadwal mengajar di tahun ajaran
                            aktif.
                        </p>
                    ) : (
                        <Form
                            {...store.form()}
                            resetOnSuccess={['material', 'notes']}
                            className="flex flex-col gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid grid-cols-1 gap-3 min-[360px]:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="date">
                                                Tanggal
                                            </Label>
                                            <Input
                                                id="date"
                                                name="date"
                                                type="date"
                                                max={today}
                                                defaultValue={today}
                                                required
                                            />
                                            <InputError message={errors.date} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="period">
                                                Jam ke-
                                            </Label>
                                            <Input
                                                id="period"
                                                name="period"
                                                type="number"
                                                min={1}
                                                max={15}
                                                defaultValue={
                                                    prefill.period ?? undefined
                                                }
                                                placeholder="1"
                                                required
                                            />
                                            <InputError
                                                message={errors.period}
                                            />
                                        </div>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="school_class_id">
                                            Kelas
                                        </Label>
                                        <Select
                                            id="school_class_id"
                                            name="school_class_id"
                                            defaultValue={
                                                prefill.school_class_id ?? ''
                                            }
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
                                        <InputError
                                            message={errors.school_class_id}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="material">Materi</Label>
                                        <Textarea
                                            id="material"
                                            name="material"
                                            rows={3}
                                            maxLength={2000}
                                            placeholder="Tuliskan pokok bahasan"
                                            required
                                        />
                                        <InputError message={errors.material} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="notes">Catatan</Label>
                                        <Textarea
                                            id="notes"
                                            name="notes"
                                            rows={3}
                                            maxLength={2000}
                                            placeholder="Catatan pertemuan (opsional)"
                                        />
                                        <InputError message={errors.notes} />
                                    </div>
                                    <Button
                                        disabled={processing}
                                        className="w-full"
                                    >
                                        {processing ? (
                                            <Spinner />
                                        ) : (
                                            <Icon name="check" />
                                        )}
                                        Simpan jurnal
                                    </Button>
                                </>
                            )}
                        </Form>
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
                                <div className="flex items-start justify-between gap-2">
                                    <p className="text-label-lg">
                                        {j.class} · Jam ke-{j.period}
                                    </p>
                                    <span className="shrink-0 text-sm font-medium text-muted-foreground">
                                        {shortDate(j.date)}
                                    </span>
                                </div>
                                {j.subject && (
                                    <p className="text-sm font-medium text-muted-foreground">
                                        {j.subject}
                                    </p>
                                )}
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
        </UserLayout>
    );
}
