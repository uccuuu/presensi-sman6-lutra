import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Icon } from '@/components/icon';
import { Spinner } from '@/components/ui/spinner';
import { UserAvatar } from '@/components/user/user-avatar';
import { destroy, update } from '@/routes/profil/photo';

// Foto dari kamera HP bisa 5-12 MB; dikecilkan dulu di perangkat agar unggahan cepat
// dan lolos batas 5 MB. Server tetap memotong 3:4 dan mengubahnya ke webp.
async function shrink(file: File): Promise<File> {
    const bitmap = await createImageBitmap(file, {
        imageOrientation: 'from-image',
    });
    const ratio = Math.min(1, 1200 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * ratio);
    canvas.height = Math.round(bitmap.height * ratio);
    canvas
        .getContext('2d')
        ?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.9),
    );

    if (!blob) {
        throw new Error('encode');
    }

    return new File([blob], 'foto-profil.jpg', { type: 'image/jpeg' });
}

/** Foto profil di halaman Profil: ketuk untuk memilih foto sendiri, terlihat oleh semua pengguna. */
export function ProfilePhoto({
    name,
    detail,
}: {
    name: string;
    detail: string;
}) {
    const avatar = usePage().props.auth.user.avatar;
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function upload(file: File) {
        setError(null);
        setBusy(true);

        try {
            router.post(
                update.url(),
                { photo: await shrink(file) },
                {
                    forceFormData: true,
                    preserveScroll: true,
                    onError: (errors) =>
                        setError(
                            errors.photo ?? 'Foto gagal diunggah. Coba lagi.',
                        ),
                    onFinish: () => setBusy(false),
                },
            );
        } catch {
            setError(
                'Berkas ini tidak bisa dibaca sebagai foto. Pilih foto JPG atau PNG.',
            );
            setBusy(false);
        }
    }

    return (
        <section className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card">
            <div className="flex items-center gap-4">
                <button
                    type="button"
                    onClick={() => input.current?.click()}
                    disabled={busy}
                    aria-label={
                        avatar ? 'Ganti foto profil' : 'Pasang foto profil'
                    }
                    className="relative shrink-0 cursor-pointer rounded-full outline-none focus-visible:ring-4 focus-visible:ring-ring disabled:cursor-wait"
                >
                    <UserAvatar
                        name={name}
                        src={avatar}
                        className="size-18 text-headline-md"
                    />
                    <span
                        aria-hidden="true"
                        className="absolute -right-0.5 -bottom-0.5 inline-flex size-7 items-center justify-center rounded-full border-2 border-card bg-primary text-primary-foreground [&_.icon]:text-base"
                    >
                        {busy ? (
                            <Spinner className="size-4" />
                        ) : (
                            <Icon name="photo_camera" />
                        )}
                    </span>
                </button>
                {/* Setinggi foto (72 px): nama dan NISN rapat di atas, sejajar tepi atas foto;
                    tautan foto terpisah di bawah, sejajar tepi bawah foto. */}
                <div className="flex h-18 min-w-0 flex-1 flex-col justify-between">
                    <div className="min-w-0">
                        <h2 className="truncate text-headline-sm">{name}</h2>
                        <p className="truncate text-sm font-medium text-muted-foreground">
                            {detail}
                        </p>
                    </div>
                    <div className="flex gap-4">
                        <button
                            type="button"
                            onClick={() => input.current?.click()}
                            disabled={busy}
                            className="relative cursor-pointer rounded-sm text-label-md leading-[1.2] text-primary after:absolute after:-inset-x-2 after:-inset-y-3.5 after:content-[''] hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-wait disabled:opacity-60"
                        >
                            {avatar ? 'Ganti foto' : 'Pasang foto'}
                        </button>
                        {avatar && (
                            <button
                                type="button"
                                onClick={() =>
                                    router.delete(destroy.url(), {
                                        preserveScroll: true,
                                    })
                                }
                                disabled={busy}
                                className="relative cursor-pointer rounded-sm text-label-md leading-[1.2] text-on-status-pelanggaran after:absolute after:-inset-x-2 after:-inset-y-3.5 after:content-[''] hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-wait disabled:opacity-60"
                            >
                                Hapus foto
                            </button>
                        )}
                    </div>
                </div>
            </div>
            <input
                ref={input}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="sr-only"
                tabIndex={-1}
                aria-hidden="true"
                onChange={(event) => {
                    const file = event.target.files?.[0];
                    event.target.value = '';

                    if (file) {
                        void upload(file);
                    }
                }}
            />
            {error && (
                <p
                    role="alert"
                    className="text-sm font-medium text-on-status-pelanggaran"
                >
                    {error}
                </p>
            )}
            <p className="text-sm text-muted-foreground">
                Foto profil terlihat oleh semua guru dan siswa yang masuk ke
                aplikasi.
            </p>
        </section>
    );
}
