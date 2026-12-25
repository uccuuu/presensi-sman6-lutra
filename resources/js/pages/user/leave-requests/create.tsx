import { Form, router } from '@inertiajs/react';
import { type ChangeEvent, useEffect, useRef, useState } from 'react';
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
type AttachmentResult =
    | { ok: true; file: File; originalSize: number | null }
    | { ok: false; error: string };

const MAX_ATTACHMENT_BYTES = 2 * 1024 * 1024;
const COMPRESS_THRESHOLD_BYTES = 1024 * 1024;
const STANDARD_IMAGE_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);
const STANDARD_IMAGE_EXTENSIONS = new Set(['.jpg', '.jpeg', '.png', '.webp']);
const HEIC_TYPES = new Set(['image/heic', 'image/heif']);
const HEIC_EXTENSIONS = new Set(['.heic', '.heif']);
const COMPRESSION_STEPS = [
    { maxEdge: 1800, quality: 0.85 },
    { maxEdge: 1600, quality: 0.78 },
    { maxEdge: 1280, quality: 0.72 },
    { maxEdge: 1024, quality: 0.65 },
] as const;

const ERROR_FORMAT = 'Format file harus JPG, PNG, WebP, atau PDF.';
const ERROR_DECODE =
    'Format foto tidak dapat dibaca browser ini. Gunakan JPG, PNG, WebP, atau PDF.';
const ERROR_PDF_SIZE =
    'Ukuran file PDF melebihi 2 MB. Pilih file PDF yang lebih kecil.';
const ERROR_COMPRESS_SIZE =
    'Ukuran foto masih melebihi 2 MB setelah dikompres. Coba foto ulang atau pilih file lain.';
const ERROR_PROCESS =
    'Foto tidak dapat diproses di browser ini. Coba pilih file lain.';

function getExtension(name: string): string {
    const dot = name.lastIndexOf('.');

    return dot >= 0 ? name.slice(dot).toLowerCase() : '';
}

function replaceExtension(name: string, ext: '.webp' | '.jpg'): string {
    const dot = name.lastIndexOf('.');
    const base = dot > 0 ? name.slice(0, dot) : name;

    return `${base}${ext}`;
}

function formatFileSize(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
}

function isStandardImageFile(file: File): boolean {
    return (
        STANDARD_IMAGE_TYPES.has(file.type) ||
        (file.type === '' &&
            STANDARD_IMAGE_EXTENSIONS.has(getExtension(file.name)))
    );
}

function isPdfFile(file: File): boolean {
    return (
        file.type === 'application/pdf' ||
        (file.type === '' && getExtension(file.name) === '.pdf')
    );
}

function canvasToBlob(
    canvas: HTMLCanvasElement,
    type: string,
    quality: number,
): Promise<Blob | null> {
    return new Promise((resolve) => canvas.toBlob(resolve, type, quality));
}

async function loadImage(file: File): Promise<HTMLImageElement> {
    const objectUrl = URL.createObjectURL(file);
    const img = new Image();

    try {
        await new Promise<void>((resolve, reject) => {
            img.onload = () => resolve();
            img.onerror = () => reject(new Error('decode'));
            img.src = objectUrl;
        });

        return img;
    } finally {
        img.onload = null;
        img.onerror = null;
        URL.revokeObjectURL(objectUrl);
    }
}

/** Kompres gambar surat izin tanpa crop, mirror, atau stempel agar teks tetap terbaca. */
async function compressImage(
    file: File,
    isStandardImage: boolean,
): Promise<AttachmentResult> {
    let img: HTMLImageElement;
    try {
        img = await loadImage(file);
    } catch {
        return { ok: false, error: ERROR_DECODE };
    }

    const maxDim = Math.max(img.naturalWidth, img.naturalHeight);
    if (!maxDim) {
        return { ok: false, error: ERROR_DECODE };
    }

    const canvas = document.createElement('canvas');
    let supportsWebp = true;

    try {
        for (const step of COMPRESSION_STEPS) {
            const scale = Math.min(1, step.maxEdge / maxDim);
            const targetW = Math.max(1, Math.round(img.naturalWidth * scale));
            const targetH = Math.max(1, Math.round(img.naturalHeight * scale));
            canvas.width = targetW;
            canvas.height = targetH;

            const ctx = canvas.getContext('2d');
            if (!ctx) {
                return { ok: false, error: ERROR_PROCESS };
            }

            // Latar putih mencegah area transparan PNG berubah hitam saat fallback JPEG.
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, targetW, targetH);
            ctx.drawImage(img, 0, 0, targetW, targetH);

            let blob: Blob | null = null;
            if (supportsWebp) {
                const webp = await canvasToBlob(
                    canvas,
                    'image/webp',
                    step.quality,
                );
                if (webp && webp.type === 'image/webp') {
                    blob = webp;
                } else {
                    supportsWebp = false;
                }
            }
            if (!blob) {
                blob = await canvasToBlob(canvas, 'image/jpeg', step.quality);
            }
            if (!blob) {
                return { ok: false, error: ERROR_PROCESS };
            }

            if (blob.size <= MAX_ATTACHMENT_BYTES) {
                if (
                    isStandardImage &&
                    file.size <= MAX_ATTACHMENT_BYTES &&
                    blob.size >= file.size
                ) {
                    return { ok: true, file, originalSize: null };
                }

                const ext = blob.type === 'image/webp' ? '.webp' : '.jpg';
                const compressed = new File(
                    [blob],
                    replaceExtension(file.name, ext),
                    { type: blob.type },
                );

                return { ok: true, file: compressed, originalSize: file.size };
            }
        }
    } finally {
        canvas.width = 0;
        canvas.height = 0;
    }

    return { ok: false, error: ERROR_COMPRESS_SIZE };
}

async function prepareAttachment(file: File): Promise<AttachmentResult> {
    if (isPdfFile(file)) {
        if (file.size > MAX_ATTACHMENT_BYTES) {
            return { ok: false, error: ERROR_PDF_SIZE };
        }

        return { ok: true, file, originalSize: null };
    }

    if (file.type === 'image/svg+xml' || file.type === 'image/gif') {
        return { ok: false, error: ERROR_FORMAT };
    }

    const isStandardImage = isStandardImageFile(file);
    const isHeic =
        HEIC_TYPES.has(file.type) ||
        (file.type === '' && HEIC_EXTENSIONS.has(getExtension(file.name)));

    if (!isStandardImage && !isHeic) {
        return { ok: false, error: ERROR_FORMAT };
    }

    if (
        isStandardImage &&
        file.size <= COMPRESS_THRESHOLD_BYTES &&
        file.size <= MAX_ATTACHMENT_BYTES
    ) {
        return { ok: true, file, originalSize: null };
    }

    return compressImage(file, isStandardImage);
}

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
    const [originalSize, setOriginalSize] = useState<number | null>(null);
    const [compressing, setCompressing] = useState(false);
    const [clientError, setClientError] = useState<string | null>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const pickSeqRef = useRef(0);
    const needsLetter = isStudent && type !== 'cepat_pulang';
    const [started, setStarted] = useState(false);

    useEffect(
        () => () => {
            if (preview) URL.revokeObjectURL(preview);
        },
        [preview],
    );

    useEffect(
        () => () => {
            pickSeqRef.current += 1;
        },
        [],
    );

    const handleFileChange = async (e: ChangeEvent<HTMLInputElement>) => {
        const seq = ++pickSeqRef.current;
        const chosen = e.target.files?.[0] ?? null;

        setClientError(null);
        setOriginalSize(null);

        if (!chosen) {
            setFile(null);
            setPreview(null);
            setCompressing(false);

            return;
        }

        setFile(null);
        setPreview(null);
        setCompressing(true);

        const result = await prepareAttachment(chosen);
        if (seq !== pickSeqRef.current) {
            return;
        }

        if (!result.ok) {
            if (inputRef.current) {
                inputRef.current.value = '';
            }
            setClientError(result.error);
            setCompressing(false);

            return;
        }

        setFile(result.file);
        setOriginalSize(result.originalSize);
        setPreview(
            isStandardImageFile(result.file)
                ? URL.createObjectURL(result.file)
                : null,
        );
        setCompressing(false);
    };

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
                transform={(data) => {
                    const next = { ...data };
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
                                                  ? file.name
                                                  : 'Pilih atau ambil foto surat'}
                                        </span>
                                        <span className="block text-sm font-medium text-muted-foreground">
                                            {compressing
                                                ? 'Mohon tunggu sebentar.'
                                                : file
                                                  ? originalSize !== null
                                                      ? `Dikompres dari ${formatFileSize(originalSize)} ke ${formatFileSize(file.size)}`
                                                      : formatFileSize(
                                                            file.size,
                                                        )
                                                  : 'JPG, PNG, WebP, atau PDF, maksimal 2 MB. Foto besar dikompres otomatis.'}
                                        </span>
                                    </span>
                                    <input
                                        ref={inputRef}
                                        type="file"
                                        name="attachment"
                                        accept="image/*,application/pdf"
                                        required={needsLetter}
                                        aria-invalid={
                                            Boolean(
                                                clientError ||
                                                errors.attachment,
                                            ) || undefined
                                        }
                                        className="sr-only"
                                        onChange={(e) => {
                                            void handleFileChange(e);
                                        }}
                                    />
                                </label>
                                <InputError
                                    message={clientError ?? undefined}
                                    role="alert"
                                />
                                <InputError message={errors.attachment} />
                            </div>
                        )}

                        <Button
                            className="w-full"
                            disabled={processing || compressing}
                        >
                            {(processing || compressing) && <Spinner />}
                            Kirim pengajuan
                        </Button>
                    </>
                )}
            </Form>
        </UserLayout>
    );
}
