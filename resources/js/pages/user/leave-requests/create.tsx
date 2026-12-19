import { Form, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Character } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { index, store } from '@/routes/leave-requests';

type Props = { isStudent: boolean; minDate: string; maxDate: string };
type Type = 'izin' | 'sakit' | 'dinas_luar' | 'cepat_pulang';

/** Buat pengajuan izin, sakit, dinas luar, atau cepat pulang (PU-09). */
export default function CreateLeaveRequest({
    isStudent,
    minDate,
    maxDate,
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
    const [type, setType] = useState<Type>('izin');
    const [start, setStart] = useState(new Date().toLocaleDateString('sv-SE'));
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const needsLetter = isStudent && type !== 'cepat_pulang';
    const [started, setStarted] = useState(false);

    useEffect(
        () => () => {
            if (preview) URL.revokeObjectURL(preview);
        },
        [preview],
    );

    // Halaman pembuka sebelum formulir (FR-ATT-00D).
    if (!started) {
        return (
            <UserLayout
                title="Buat pengajuan"
                back={index.url()}
                width="narrow"
            >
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
        <UserLayout title="Buat pengajuan" back={index.url()} width="narrow">
            <Form
                {...store.form()}
                encType="multipart/form-data"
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
                                <div className="grid gap-2">
                                    <Label htmlFor="starts_on">
                                        Dari tanggal
                                    </Label>
                                    <Input
                                        id="starts_on"
                                        name="starts_on"
                                        type="date"
                                        min={minDate}
                                        max={maxDate}
                                        value={start}
                                        onChange={(e) =>
                                            setStart(e.target.value)
                                        }
                                        required
                                    />
                                    <InputError message={errors.starts_on} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="ends_on">
                                        Sampai tanggal
                                    </Label>
                                    <Input
                                        id="ends_on"
                                        name="ends_on"
                                        type="date"
                                        min={start}
                                        max={maxDate}
                                        defaultValue={start}
                                        key={start}
                                        required
                                    />
                                    <InputError message={errors.ends_on} />
                                </div>
                            </div>
                        )}
                        {type === 'cepat_pulang' && (
                            <>
                                <input
                                    type="hidden"
                                    name="starts_on"
                                    value={new Date().toLocaleDateString(
                                        'sv-SE',
                                    )}
                                />
                                <input
                                    type="hidden"
                                    name="ends_on"
                                    value={new Date().toLocaleDateString(
                                        'sv-SE',
                                    )}
                                />
                            </>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="reason">Keterangan</Label>
                            <textarea
                                id="reason"
                                name="reason"
                                rows={4}
                                maxLength={1000}
                                required
                                placeholder="Tuliskan alasan pengajuan"
                                className="rounded-md border border-input bg-background px-4 py-3 text-base outline-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:bg-card focus-visible:ring-1 focus-visible:ring-primary"
                            />
                            <InputError message={errors.reason} />
                        </div>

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
                                    ) : (
                                        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                                            <Icon name="upload_file" />
                                        </span>
                                    )}
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-label-lg">
                                            {file
                                                ? file.name
                                                : 'Pilih atau ambil foto surat'}
                                        </span>
                                        <span className="block text-sm font-medium text-muted-foreground">
                                            JPG, PNG, atau PDF, maksimal 2 MB
                                        </span>
                                    </span>
                                    <input
                                        type="file"
                                        name="attachment"
                                        accept="image/*,application/pdf"
                                        required={needsLetter}
                                        className="sr-only"
                                        onChange={(e) => {
                                            const chosen =
                                                e.target.files?.[0] ?? null;
                                            setFile(chosen);
                                            setPreview(
                                                chosen &&
                                                    chosen.type.startsWith(
                                                        'image/',
                                                    )
                                                    ? URL.createObjectURL(
                                                          chosen,
                                                      )
                                                    : null,
                                            );
                                        }}
                                    />
                                </label>
                                <InputError message={errors.attachment} />
                            </div>
                        )}

                        <Button className="w-full" disabled={processing}>
                            {processing && <Spinner />}
                            Kirim pengajuan
                        </Button>
                    </>
                )}
            </Form>
        </UserLayout>
    );
}
