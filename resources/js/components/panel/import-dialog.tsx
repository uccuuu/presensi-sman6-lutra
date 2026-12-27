import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Select } from '@/components/user/form';
import { cn } from '@/lib/utils';
import { store, template } from '@/routes/panel/import';

export type ImportKind = 'siswa' | 'guru' | 'pegawai';
export type ImportColumn = {
    key: string;
    label: string;
    required: boolean;
    hint: string;
};

const NOUNS: Record<ImportKind, string> = {
    siswa: 'siswa',
    guru: 'guru',
    pegawai: 'tenaga kependidikan',
};

/** Token CSRF dari cookie XSRF-TOKEN (Laravel menerimanya lewat header X-XSRF-TOKEN). */
function xsrf(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** Tombol unduh templat sesuai jenis data halaman ini. */
export function TemplateButton({
    kind,
    className,
}: {
    kind: ImportKind;
    className?: string;
}) {
    return (
        <Button asChild variant="outline" className={cn('min-h-12', className)}>
            <a href={template.url(kind)}>
                <Icon name="download" />
                Unduh templat
            </a>
        </Button>
    );
}

/**
 * Impor Excel di halaman data (FR-DATA-01). Semua baris diperiksa dulu; bila ada yang salah
 * tidak ada yang disimpan dan alasannya tampil per baris. Bila benar, berkas akun langsung terunduh.
 */
export function ImportDialog({
    kind,
    columns,
    classes = [],
    classId = null,
    open,
    onClose,
}: {
    kind: ImportKind;
    columns: ImportColumn[];
    classes?: { id: number; name: string }[];
    classId?: number | null;
    open: boolean;
    onClose: () => void;
}) {
    const [file, setFile] = useState<File | null>(null);
    const [target, setTarget] = useState<string>(
        classId ? String(classId) : '',
    );
    const [sending, setSending] = useState(false);
    const [problems, setProblems] = useState<string[]>([]);
    const [classError, setClassError] = useState<string | undefined>();
    /** Ringkasan impor sebagian: sebagian baris tersimpan, sisanya gagal. */
    const [partial, setPartial] = useState<{
        saved: number;
        existing: number;
        failed: number;
    } | null>(null);

    const reset = () => {
        setFile(null);
        setProblems([]);
        setClassError(undefined);
        setPartial(null);
        setSending(false);
    };

    const submit = async () => {
        if (!file) {
            return;
        }
        setSending(true);
        setProblems([]);
        setClassError(undefined);
        setPartial(null);
        const body = new FormData();
        body.append('file', file);
        if (kind === 'siswa' && target) {
            body.append('school_class_id', target);
        }

        try {
            const response = await fetch(store.url(kind), {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrf(),
                },
            });

            if (response.status === 422) {
                const data = (await response.json()) as {
                    errors?: Record<string, string[]>;
                };
                setProblems(
                    (data.errors?.file ?? []).flatMap((line) =>
                        line.split('\n'),
                    ),
                );
                setClassError(data.errors?.school_class_id?.[0]);

                return;
            }
            if (!response.ok) {
                setProblems([
                    response.status === 429
                        ? 'Terlalu banyak percobaan. Tunggu satu menit lalu coba lagi.'
                        : 'Berkas belum bisa diimpor. Muat ulang halaman lalu coba lagi.',
                ]);

                return;
            }

            // Berkas akun berisi username dan sandi awal: diunduh sekali, tidak disimpan di server.
            const name =
                response.headers
                    .get('content-disposition')
                    ?.match(/filename="?([^";]+)"?/)?.[1] ??
                `akun-${kind}.xlsx`;
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = name;
            link.click();
            URL.revokeObjectURL(url);
            router.reload();

            const failed = Number(response.headers.get('X-Import-Failed') ?? 0);
            const existing = Number(
                response.headers.get('X-Import-Existing') ?? 0,
            );
            if (failed > 0 || existing > 0) {
                // Dialog tetap terbuka agar admin melihat ringkasan dan baris yang perlu diperbaiki.
                setFile(null);
                setPartial({
                    saved: Number(response.headers.get('X-Import-Saved') ?? 0),
                    existing,
                    failed,
                });

                return;
            }
            reset();
            onClose();
        } catch {
            setProblems(['Koneksi terputus. Periksa internet lalu coba lagi.']);
        } finally {
            setSending(false);
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!value && !sending) {
                    reset();
                    onClose();
                }
            }}
        >
            <DialogContent size="lg">
                <DialogTitle>Impor data {NOUNS[kind]} dari Excel</DialogTitle>
                <DialogDescription>
                    Isi templat, lalu unggah di sini. Baris yang salah dilewati
                    dan dilaporkan; baris yang sudah terdaftar tidak dimasukkan
                    lagi.
                </DialogDescription>

                <div className="flex flex-col gap-4">
                    <TemplateButton kind={kind} className="self-start" />

                    <details className="rounded-md bg-background p-3">
                        <summary className="cursor-pointer text-label-md">
                            Kolom templat
                        </summary>
                        <ul className="mt-2 grid gap-1 text-sm font-medium text-muted-foreground">
                            {columns.map((column) => (
                                <li key={column.key}>
                                    <span className="font-semibold text-foreground">
                                        {column.label}
                                    </span>
                                    {column.required && (
                                        <span className="ml-1 text-destructive">
                                            (wajib)
                                        </span>
                                    )}
                                    : {column.hint}
                                </li>
                            ))}
                        </ul>
                    </details>

                    {kind === 'siswa' && (
                        <div className="grid gap-2">
                            <Label htmlFor="import_class">Kelas tujuan</Label>
                            <Select
                                id="import_class"
                                value={target}
                                onChange={(event) =>
                                    setTarget(event.target.value)
                                }
                            >
                                <option value="">Tanpa kelas</option>
                                {classes.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </Select>
                            <p className="text-sm font-medium text-muted-foreground">
                                Semua siswa di berkas masuk ke kelas ini.
                            </p>
                            <InputError message={classError} />
                        </div>
                    )}

                    <label
                        className={cn(
                            'flex min-h-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed px-4 py-4 text-center focus-within:ring-2 focus-within:ring-ring',
                            file
                                ? 'border-primary bg-accent'
                                : 'border-input bg-background hover:border-primary',
                        )}
                    >
                        <Icon
                            name="upload_file"
                            className="text-3xl text-primary"
                        />
                        <span className="text-label-lg break-all text-primary">
                            {file ? file.name : 'Pilih berkas Excel atau CSV'}
                        </span>
                        <span className="text-sm font-medium text-muted-foreground">
                            .xlsx atau .csv, paling besar 2 MB dan 1500 baris
                        </span>
                        <input
                            type="file"
                            accept=".xlsx,.csv"
                            className="sr-only"
                            onChange={(event) => {
                                setFile(event.target.files?.[0] ?? null);
                                setProblems([]);
                            }}
                        />
                    </label>

                    {partial && (
                        <div
                            role="status"
                            className="rounded-md bg-status-perhatian p-3 text-sm font-medium text-on-status-perhatian"
                        >
                            <p className="text-label-md">
                                {partial.saved} akun baru tersimpan
                                {partial.existing > 0 &&
                                    `, ${partial.existing} sudah terdaftar`}
                                {partial.failed > 0 &&
                                    `, ${partial.failed} baris gagal`}
                                .
                            </p>
                            <p className="mt-1">
                                {partial.failed > 0
                                    ? 'Berkas hasil sudah terunduh: lembar Akun berisi username dan sandi awal akun baru, lembar Gagal berisi baris yang gagal beserta alasannya. Perbaiki baris itu lalu unggah lagi; baris yang sudah terdaftar akan dilewati.'
                                    : 'Berkas berisi username dan sandi awal akun baru sudah terunduh. Baris yang sudah terdaftar dilewati.'}
                            </p>
                        </div>
                    )}

                    {problems.length > 0 && (
                        <div
                            role="alert"
                            className="max-h-48 overflow-y-auto rounded-md bg-status-pelanggaran p-3 text-sm font-medium text-on-status-pelanggaran"
                        >
                            <p className="text-label-md">
                                Tidak ada data baru yang disimpan:
                            </p>
                            <ul className="mt-1 list-disc pl-5">
                                {problems.map((line, i) => (
                                    <li key={i}>{line}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <p className="flex items-start gap-2 rounded-md bg-status-perhatian px-3 py-2 text-sm font-medium text-on-status-perhatian">
                        <Icon name="lock" className="shrink-0 text-xl" />
                        Baris yang benar langsung tersimpan dan berkas berisi
                        username dan sandi awal terunduh. Simpan berkas itu
                        baik-baik.
                    </p>

                    <Button
                        type="button"
                        className="min-h-12"
                        disabled={!file || sending}
                        onClick={submit}
                    >
                        {sending ? <Spinner /> : <Icon name="upload_file" />}
                        {sending ? 'Memeriksa berkas…' : 'Periksa dan simpan'}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
