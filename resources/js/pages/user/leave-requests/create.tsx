import { Form, router } from '@inertiajs/react';
import { getISODay, parseISO } from 'date-fns';
import { type ChangeEvent, useEffect, useRef, useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    initialSubstitutes,
    SubstituteFields,
    substitutePayload,
} from '@/components/user/substitute-fields';
import type {
    ClassLeft,
    TeacherOption,
} from '@/components/user/substitute-fields';
import { Character } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { todayWita } from '@/lib/date';
import { shrinkImage } from '@/lib/image';
import { cn } from '@/lib/utils';
import { index, store, update } from '@/routes/leave-requests';

type Type = 'izin' | 'sakit' | 'dinas_luar' | 'cepat_pulang';
type Props = {
    isStudent: boolean;
    minDate: string;
    maxDate: string;
    /** Kelas yang diajar tiap hari dalam seminggu, hari sekolah, dan pilihan guru pengganti; kosong bila tidak mengajar. */
    weekly: (Omit<ClassLeft, 'date'> & { day: number })[];
    schoolDates: string[];
    teachers: TeacherOption[];
    /** Terisi saat mengubah pengajuan yang belum diputuskan. */
    leave: {
        id: number;
        type: Type;
        starts_on: string;
        ends_on: string;
        reason: string;
        has_attachment: boolean;
        substitutes: {
            date: string;
            school_class_id: number;
            teacher_id: number;
        }[];
    } | null;
};
const MAX_PDF_BYTES = 2 * 1024 * 1024;

/** Buat atau ubah pengajuan izin, sakit, dinas luar, atau cepat pulang (PU-09). */
export default function CreateLeaveRequest({
    isStudent,
    minDate,
    maxDate,
    weekly,
    schoolDates,
    teachers,
    leave,
}: Props) {
    const types: [Type, string][] = isStudent
        ? [
              ['izin', 'Izin'],
              ['sakit', 'Sakit'],
              ['cepat_pulang', 'Cepat pulang'],
          ]
        : [
              ['izin', 'Izin'],
              ['sakit', 'Sakit'],
              ['dinas_luar', 'Dinas luar'],
              ['cepat_pulang', 'Cepat pulang'],
          ];
    const today = todayWita();
    const [type, setType] = useState<Type>(leave?.type ?? 'izin');
    const [start, setStart] = useState(leave?.starts_on ?? today);
    const [end, setEnd] = useState(leave?.ends_on ?? today);
    const [substitutes, setSubstitutes] = useState(() =>
        initialSubstitutes(leave?.substitutes ?? []),
    );
    const [first, last] =
        type === 'cepat_pulang' ? [today, today] : [start, end];
    const classesLeft = schoolDates
        .filter((date) => date >= first && date <= last)
        .flatMap((date) =>
            weekly
                .filter((row) => row.day === getISODay(parseISO(date)))
                .map((row) => ({ ...row, date })),
        );
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [compressing, setCompressing] = useState(false);
    const [clientError, setClientError] = useState<string | null>(null);
    // Pilihan terakhir yang berlaku bila pengguna memilih foto lain saat foto pertama masih diproses.
    const latestPick = useRef<File | null>(null);
    const needsLetter =
        isStudent && type !== 'cepat_pulang' && !leave?.has_attachment;
    const [started, setStarted] = useState(leave !== null);
    const title = leave ? 'Ubah pengajuan' : 'Buat pengajuan';

    useEffect(
        () => () => {
            if (preview) URL.revokeObjectURL(preview);
        },
        [preview],
    );

    const pick = async (event: ChangeEvent<HTMLInputElement>) => {
        const input = event.target;
        const chosen = input.files?.[0] ?? null;
        latestPick.current = chosen;
        setFile(null);
        setPreview(null);
        setClientError(null);

        if (!chosen) {
            return;
        }

        const isPdf = chosen.type === 'application/pdf';

        if (isPdf && chosen.size > MAX_PDF_BYTES) {
            setClientError('PDF lebih dari 2 MB. Pilih PDF yang lebih kecil.');
            input.value = '';

            return;
        }

        setCompressing(true);

        try {
            const ready = isPdf
                ? chosen
                : await shrinkImage(chosen, 1600, 'surat.jpg');

            if (latestPick.current === chosen) {
                setFile(ready);
                setPreview(isPdf ? null : URL.createObjectURL(ready));
            }
        } catch {
            setClientError(
                'Berkas ini tidak bisa dibaca. Pilih foto JPG, PNG, WebP, atau PDF.',
            );
            input.value = '';
        } finally {
            setCompressing(false);
        }
    };

    // Halaman pembuka sebelum formulir (FR-ATT-00D).
    if (!started) {
        return (
            <UserLayout title={title} back={index.url()} width="narrow">
                <section className="flex flex-col items-center gap-3 rounded-xl border border-border bg-card p-6 text-center shadow-card">
                    <Character className="h-36 w-auto" />
                    <h2 className="text-headline-md">
                        Tidak bisa hadir penuh?
                    </h2>
                    <p className="text-base text-muted-foreground">
                        {isStudent
                            ? 'Ajukan izin atau sakit dengan foto surat bertanda tangan orang tua, atau ajukan cepat pulang. Wali kelas akan memeriksanya.'
                            : 'Ajukan izin, sakit, dinas luar, atau cepat pulang beserta lampirannya. Admin sekolah akan memeriksanya.'}
                    </p>
                    <Button
                        className="mt-2 w-full"
                        onClick={() => setStarted(true)}
                    >
                        Lanjut isi pengajuan
                    </Button>
                </section>
            </UserLayout>
        );
    }

    return (
        <UserLayout title={title} back={index.url()} width="narrow">
            <Form
                {...(leave ? update.form(leave.id) : store.form())}
                encType="multipart/form-data"
                onBefore={() => !compressing}
                transform={(data) => {
                    const next: typeof data = {
                        ...data,
                        substitutes: substitutePayload(
                            classesLeft,
                            substitutes,
                        ),
                    };
                    if (type !== 'cepat_pulang' && file) {
                        next.attachment = file;
                    } else {
                        delete next.attachment;
                    }

                    return next;
                }}
                onSuccess={() => router.visit(index.url())}
                className="flex flex-col gap-4 rounded-lg border border-border bg-card p-4 shadow-card"
            >
                {({ processing, errors }) => (
                    <>
                        <fieldset>
                            <legend className="mb-2 text-label-md">
                                Jenis pengajuan
                            </legend>
                            <div
                                className={cn(
                                    'grid gap-2',
                                    types.length === 4
                                        ? 'grid-cols-2 sm:grid-cols-4'
                                        : 'grid-cols-3',
                                )}
                            >
                                {types.map(([value, label]) => (
                                    <label
                                        key={value}
                                        className={cn(
                                            'flex min-h-12 cursor-pointer items-center justify-center rounded-md border px-2 text-center text-label-md focus-within:ring-2 focus-within:ring-ring',
                                            type === value
                                                ? 'border-2 border-primary bg-accent text-primary'
                                                : 'border-input bg-background',
                                        )}
                                    >
                                        <input
                                            type="radio"
                                            name="type"
                                            value={value}
                                            checked={type === value}
                                            onChange={() => setType(value)}
                                            className="sr-only"
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                            <InputError
                                message={errors.type}
                                className="mt-2"
                            />
                        </fieldset>

                        {type === 'cepat_pulang' ? (
                            <p className="rounded-md bg-status-keterangan px-3 py-2 text-sm font-medium text-on-status-keterangan">
                                Cepat pulang berlaku untuk hari ini.
                            </p>
                        ) : (
                            <div className="grid gap-3 min-[400px]:grid-cols-2">
                                <Field
                                    id="starts_on"
                                    label="Dari tanggal"
                                    error={errors.starts_on}
                                >
                                    <Input
                                        id="starts_on"
                                        name="starts_on"
                                        type="date"
                                        min={minDate}
                                        max={maxDate}
                                        value={start}
                                        onChange={(e) => {
                                            setStart(e.target.value);
                                            setEnd(e.target.value);
                                        }}
                                        required
                                    />
                                </Field>
                                <Field
                                    id="ends_on"
                                    label="Sampai tanggal"
                                    error={errors.ends_on}
                                >
                                    <Input
                                        id="ends_on"
                                        name="ends_on"
                                        type="date"
                                        min={start}
                                        max={maxDate}
                                        value={end}
                                        onChange={(e) => setEnd(e.target.value)}
                                        required
                                    />
                                </Field>
                            </div>
                        )}
                        {type === 'cepat_pulang' && (
                            <>
                                <input
                                    type="hidden"
                                    name="starts_on"
                                    value={today}
                                />
                                <input
                                    type="hidden"
                                    name="ends_on"
                                    value={today}
                                />
                            </>
                        )}

                        <Field
                            id="reason"
                            label="Keterangan"
                            error={errors.reason}
                        >
                            <textarea
                                id="reason"
                                name="reason"
                                rows={4}
                                maxLength={1000}
                                required
                                defaultValue={leave?.reason}
                                placeholder="Tuliskan alasan pengajuan"
                                className="rounded-md border border-input bg-background px-4 py-3 text-base outline-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:bg-card focus-visible:ring-1 focus-visible:ring-primary"
                            />
                        </Field>

                        {type !== 'cepat_pulang' && (
                            <div className="grid gap-2">
                                <span className="text-label-md">
                                    {isStudent
                                        ? 'Foto surat bertanda tangan orang tua'
                                        : 'Lampiran (opsional)'}
                                </span>
                                <label className="flex min-h-16 cursor-pointer items-center gap-3 rounded-md border border-dashed border-input bg-background p-3 focus-within:ring-2 focus-within:ring-ring hover:bg-accent">
                                    {preview ? (
                                        <img
                                            src={preview}
                                            alt="Pratinjau lampiran"
                                            className="size-14 shrink-0 rounded-sm object-cover"
                                        />
                                    ) : compressing ? (
                                        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                                            <Spinner />
                                        </span>
                                    ) : (
                                        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                                            <Icon name="upload_file" />
                                        </span>
                                    )}
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-label-lg">
                                            {compressing
                                                ? 'Memproses foto...'
                                                : file
                                                  ? preview
                                                      ? 'Foto terpilih'
                                                      : file.name
                                                  : leave?.has_attachment
                                                    ? 'Lampiran lama tetap dipakai'
                                                    : 'Pilih atau ambil foto surat'}
                                        </span>
                                        <span className="block text-sm font-medium text-muted-foreground">
                                            {compressing
                                                ? 'Mohon tunggu sebentar.'
                                                : file
                                                  ? 'Siap dikirim. Ketuk untuk mengganti.'
                                                  : leave?.has_attachment
                                                    ? 'Ketuk untuk mengganti foto atau PDF.'
                                                    : 'Foto dari kamera atau galeri, atau PDF maksimal 2 MB.'}
                                        </span>
                                    </span>
                                    <input
                                        type="file"
                                        name="attachment"
                                        accept="image/*,application/pdf"
                                        required={needsLetter && !file}
                                        aria-invalid={
                                            Boolean(
                                                clientError ||
                                                errors.attachment,
                                            ) || undefined
                                        }
                                        className="sr-only"
                                        onChange={(event) => void pick(event)}
                                    />
                                </label>
                                <InputError
                                    message={clientError ?? undefined}
                                    role="alert"
                                />
                                <InputError message={errors.attachment} />
                            </div>
                        )}

                        {classesLeft.length > 0 && (
                            <fieldset className="grid gap-3">
                                <legend className="text-label-md">
                                    Guru pengganti (opsional)
                                </legend>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Pilih guru yang mengajar kelas Anda selama
                                    pengajuan ini. Ia diberi tahu setelah admin
                                    menyetujui, lalu mengisi jurnalnya.
                                </p>
                                <SubstituteFields
                                    idPrefix="ganti"
                                    rows={classesLeft}
                                    teachers={teachers}
                                    value={substitutes}
                                    onChange={setSubstitutes}
                                />
                                <InputError
                                    message={
                                        Object.entries(errors).find(([key]) =>
                                            key.startsWith('substitutes'),
                                        )?.[1]
                                    }
                                />
                            </fieldset>
                        )}

                        <Button
                            className="w-full"
                            disabled={processing || compressing}
                        >
                            {(processing || compressing) && <Spinner />}
                            {leave ? 'Simpan perubahan' : 'Kirim pengajuan'}
                        </Button>
                    </>
                )}
            </Form>
        </UserLayout>
    );
}
