import { useEffect, useRef, useState } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { shrinkImage } from '@/lib/image';

/**
 * Pilih satu gambar (opsional): dikecilkan di perangkat, ditampilkan pratinjaunya, bisa dihapus.
 * `current` = gambar yang sudah tersimpan, saat mengubah pengumuman.
 */
export function ImagePicker({
    value,
    current = null,
    onChange,
    error,
}: {
    value: File | null;
    current?: string | null;
    onChange: (file: File | null) => void;
    error?: string;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [preview, setPreview] = useState<string | null>(null);

    useEffect(() => {
        if (!value) {
            setPreview(null);

            return;
        }
        const url = URL.createObjectURL(value);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [value]);

    async function pick(file: File | undefined) {
        if (!file) {
            return;
        }
        setProblem(null);
        setBusy(true);
        try {
            onChange(await shrinkImage(file, 1600, 'gambar-pengumuman.jpg'));
        } catch {
            setProblem(
                'Berkas ini tidak bisa dibaca sebagai gambar. Pilih foto JPG, PNG, atau WebP.',
            );
        } finally {
            setBusy(false);
            if (input.current) {
                input.current.value = '';
            }
        }
    }

    return (
        <div className="grid gap-2">
            <span className="text-sm leading-none font-medium">
                Gambar (opsional)
            </span>
            {(preview ?? current) ? (
                <div className="flex flex-col gap-2 min-[600px]:flex-row min-[600px]:items-end">
                    <img
                        src={preview ?? current ?? undefined}
                        alt="Pratinjau gambar pengumuman"
                        className="max-h-56 w-auto max-w-full self-start rounded-md border border-border object-contain"
                    />
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => input.current?.click()}
                        >
                            <Icon name="photo_camera" />
                            Ganti
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            className="text-destructive hover:bg-destructive/10"
                            onClick={() => onChange(null)}
                        >
                            <Icon name="delete" />
                            Hapus
                        </Button>
                    </div>
                </div>
            ) : (
                <Button
                    type="button"
                    variant="outline"
                    className="justify-self-start max-[599px]:w-full"
                    disabled={busy}
                    onClick={() => input.current?.click()}
                >
                    {busy ? <Spinner /> : <Icon name="photo_camera" />}
                    Tambah gambar
                </Button>
            )}
            <input
                ref={input}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="sr-only"
                tabIndex={-1}
                aria-hidden="true"
                onChange={(event) => void pick(event.target.files?.[0])}
            />
            <p className="text-sm font-medium text-muted-foreground">
                Poster, jadwal, atau surat edaran. JPG, PNG, atau WebP.
            </p>
            <InputError message={problem ?? error} />
        </div>
    );
}
