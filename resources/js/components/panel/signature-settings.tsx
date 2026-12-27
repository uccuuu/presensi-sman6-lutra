import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { SignatureBlock } from '@/components/user/student-card';
import { Panel } from '@/components/user/ui';
import { extractInk } from '@/lib/image';
import { destroy, store } from '@/routes/panel/settings/card-image';
import type { SignatureBlock as Block } from '@/types/app';

/** Tanda tangan dan stempel kepala sekolah di kartu pelajar, dengan pratinjau blok kartu yang sebenarnya. */
export function SignatureSettings({ block }: { block: Block }) {
    return (
        <Panel title="Tanda tangan dan stempel">
            <p className="-mt-1 mb-4 text-sm font-medium text-muted-foreground">
                Foto tanda tangan atau stempel di atas kertas putih polos.
                Kertasnya dihapus otomatis. Ganti keduanya bila kepala sekolah
                berganti.
            </p>
            <div className="grid gap-4 min-[840px]:grid-cols-2">
                <div className="flex flex-col gap-4">
                    <Slot
                        part="ttd"
                        label="Tanda tangan"
                        filled={block.signature !== null}
                    />
                    <Slot
                        part="stempel"
                        label="Stempel"
                        filled={block.stamp !== null}
                    />
                </div>
                <figure className="grid content-start gap-2">
                    <figcaption className="text-label-md">
                        Pratinjau di kartu
                    </figcaption>
                    <div className="flex min-h-40 items-center justify-center overflow-hidden rounded-md border border-border bg-white p-4">
                        {/* Lebar kartu semu 36 rem: ukuran blok (cqw) mengikuti lebar wadah ini. */}
                        <div className="@container flex w-[36rem] shrink-0 justify-center">
                            <SignatureBlock block={block} />
                        </div>
                    </div>
                </figure>
            </div>
        </Panel>
    );
}

function Slot({
    part,
    label,
    filled,
}: {
    part: 'ttd' | 'stempel';
    label: string;
    filled: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string>();
    const [removing, setRemoving] = useState(false);

    async function upload(file: File | undefined) {
        if (!file) {
            return;
        }
        setProblem(undefined);
        setBusy(true);
        try {
            router.post(
                store.url(part),
                { image: await extractInk(file) },
                {
                    preserveScroll: true,
                    onError: (errors) => setProblem(errors.image),
                    onFinish: () => setBusy(false),
                },
            );
        } catch {
            setBusy(false);
            setProblem(
                'Tintanya tidak terbaca. Foto lebih dekat di kertas putih polos yang terang.',
            );
        }
    }

    return (
        <div className="grid gap-2 rounded-md border border-border bg-background p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p className="text-label-lg">{label}</p>
                    <p className="text-sm font-medium text-muted-foreground">
                        {filled ? 'Terpasang di kartu' : 'Belum ada'}
                    </p>
                </div>
                <div className="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={() => input.current?.click()}
                    >
                        {busy ? <Spinner /> : <Icon name="upload_file" />}
                        {filled ? 'Ganti' : 'Unggah'}
                    </Button>
                    {filled && (
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={busy}
                            aria-label={`Hapus ${label.toLowerCase()}`}
                            className="px-3 text-destructive hover:bg-destructive/10"
                            onClick={() => setRemoving(true)}
                        >
                            <Icon name="delete" />
                        </Button>
                    )}
                </div>
            </div>
            <InputError message={problem} />
            <input
                ref={input}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="sr-only"
                tabIndex={-1}
                aria-hidden="true"
                onChange={(event) => {
                    void upload(event.target.files?.[0]);
                    event.target.value = '';
                }}
            />
            <ConfirmDialog
                open={removing}
                title={`Hapus ${label.toLowerCase()}?`}
                description="Kartu pelajar semua siswa langsung tampil tanpa gambar ini."
                confirm="Hapus"
                destructive
                onConfirm={() => {
                    setRemoving(false);
                    router.delete(destroy.url(part), { preserveScroll: true });
                }}
                onCancel={() => setRemoving(false)}
            />
        </div>
    );
}
