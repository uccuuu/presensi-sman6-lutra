import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/user/form';
import { Chip, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { index, store, template } from '@/routes/panel/import';

type Kind = 'siswa' | 'guru' | 'pegawai';

const KINDS: [Kind, string][] = [
    ['siswa', 'Data siswa dan kelas'],
    ['guru', 'Data guru'],
    ['pegawai', 'Data tenaga kependidikan'],
];

type Column = { key: string; label: string; required: boolean; hint: string };

/**
 * Impor Excel (PA-09, FR-DATA-01). Semua baris diperiksa dulu; bila ada yang salah tidak ada yang disimpan.
 * Formulir dikirim biasa (bukan Inertia) karena hasil yang valid langsung terunduh sebagai berkas akun.
 */
export default function Import({
    kind,
    columns,
    classes,
    classId,
    maxRows,
    csrf,
}: {
    kind: Kind;
    columns: Column[];
    classes: { id: number; name: string }[];
    classId: number | null;
    maxRows: number;
    csrf: string;
}) {
    const errors = usePage().props.errors as Record<string, string>;
    const [file, setFile] = useState<File | null>(null);
    const [sending, setSending] = useState(false);
    const [targetClass, setTargetClass] = useState(classId ?? '');

    // Galat impor berbentuk "Baris 14: ..." per baris.
    const problems = (errors.file ?? '')
        .split('\n')
        .filter(Boolean)
        .map((line) => {
            const match = line.match(/^Baris (\d+): (.*)$/);

            return match
                ? { row: match[1], reason: match[2] }
                : { row: '', reason: line };
        });
    const step = problems.length ? 3 : file ? 2 : 1;

    return (
        <UserLayout title="Impor Excel" panel>
            <ol className="grid grid-cols-3 gap-2 rounded-lg border border-border bg-card p-2 shadow-card">
                {['Pilih jenis data', 'Unggah file', 'Periksa hasil'].map(
                    (label, i) => (
                        <li
                            key={label}
                            aria-current={step === i + 1 ? 'step' : undefined}
                            className="flex min-h-12 items-center gap-2 rounded-md px-2 min-[600px]:px-3"
                        >
                            <span
                                className={cn(
                                    'inline-flex size-8 shrink-0 items-center justify-center rounded-sm text-label-md',
                                    step === i + 1
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-accent text-primary',
                                )}
                            >
                                {i + 1}
                            </span>
                            <span className="text-label-sm min-[600px]:text-label-md">
                                {label}
                            </span>
                        </li>
                    ),
                )}
            </ol>

            <Panel>
                <form
                    method="post"
                    action={store.url(kind)}
                    encType="multipart/form-data"
                    onSubmit={() => setSending(true)}
                    className="flex flex-col gap-4"
                >
                    <input type="hidden" name="_token" value={csrf} />
                    <div className="flex flex-col gap-2 min-[840px]:flex-row min-[840px]:items-end">
                        <div className="flex flex-1 flex-col gap-2">
                            <Label htmlFor="kind">
                                Jenis data yang diimpor
                            </Label>
                            <Select
                                id="kind"
                                value={kind}
                                onChange={(event) =>
                                    router.get(
                                        index.url({
                                            query: {
                                                jenis: event.target.value,
                                            },
                                        }),
                                        {},
                                        { replace: true },
                                    )
                                }
                            >
                                {KINDS.map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </Select>
                        </div>
                        <Button
                            asChild
                            variant="ghost"
                            className="min-h-12 self-start min-[840px]:self-auto"
                        >
                            <a href={template.url(kind)}>
                                <Icon name="download" />
                                Unduh templat Excel
                            </a>
                        </Button>
                    </div>

                    {kind === 'siswa' && (
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="school_class_id">
                                Kelas tujuan
                            </Label>
                            <Select
                                id="school_class_id"
                                name="school_class_id"
                                value={targetClass}
                                onChange={(event) =>
                                    setTargetClass(event.target.value)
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
                                Semua siswa di berkas masuk ke kelas ini. Impor
                                satu berkas untuk tiap kelas.
                            </p>
                            <InputError message={errors.school_class_id} />
                        </div>
                    )}

                    <div className="rounded-md bg-background p-3">
                        <p className="text-label-md">Kolom templat</p>
                        <p className="text-sm font-medium text-muted-foreground">
                            Templat juga memuat lembar Petunjuk. Kolom tanpa
                            tanda wajib boleh dikosongkan dan dilengkapi nanti.
                        </p>
                        <ul className="mt-2 grid gap-x-6 gap-y-2 text-sm font-medium text-muted-foreground min-[600px]:grid-cols-2">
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
                    </div>

                    <label
                        className={cn(
                            'flex min-h-28 cursor-pointer flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed px-4 py-5 text-center focus-within:ring-2 focus-within:ring-ring',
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
                            {file
                                ? 'Klik untuk mengganti berkas'
                                : `.xlsx atau .csv, paling besar 2 MB dan ${maxRows} baris`}
                        </span>
                        <input
                            type="file"
                            name="file"
                            required
                            accept=".xlsx,.csv"
                            className="sr-only"
                            onChange={(event) => {
                                setFile(event.target.files?.[0] ?? null);
                                setSending(false);
                            }}
                        />
                    </label>

                    <p className="flex items-start gap-2 rounded-md bg-status-perhatian px-3 py-2 text-sm font-medium text-on-status-perhatian">
                        <Icon name="lock" className="shrink-0 text-xl" />
                        Bila semua baris benar, berkas berisi username dan sandi
                        awal langsung terunduh. Sandi tidak disimpan dan tidak
                        bisa dilihat lagi, jadi simpan berkas itu baik-baik.
                    </p>

                    <Button
                        type="submit"
                        disabled={!file || sending}
                        className="min-h-12 self-end"
                    >
                        <Icon name="upload_file" />
                        {sending ? 'Memeriksa berkas…' : 'Periksa dan simpan'}
                    </Button>
                </form>
            </Panel>

            {problems.length > 0 && (
                <Panel
                    title="Hasil pemeriksaan berkas"
                    action={
                        <Chip
                            tone="pelanggaran"
                            icon="error"
                            label="Tidak ada yang disimpan"
                        />
                    }
                >
                    <p className="mb-3 text-sm font-medium text-muted-foreground">
                        Perbaiki baris berikut di Excel lalu unggah lagi. Nomor
                        baris sesuai Excel (baris 1 adalah judul kolom).
                    </p>
                    {problems.some((problem) => problem.row) ? (
                        <div className="overflow-x-auto rounded-md border border-border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-background text-label-md">
                                    <tr>
                                        <th className="w-20 px-3 py-3">
                                            Baris
                                        </th>
                                        <th className="px-3 py-3">Alasan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {problems.map((problem, i) => (
                                        <tr key={i}>
                                            <td className="px-3 py-3 tabular-nums">
                                                {problem.row}
                                            </td>
                                            <td className="px-3 py-3 font-medium text-destructive">
                                                {problem.reason}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <InputError message={problems[0].reason} />
                    )}
                </Panel>
            )}
        </UserLayout>
    );
}
