import { router } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { ConfirmDialog } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import {
    destroy,
    destroyDevice,
    resetDevices,
    resetPassword,
    showPassword,
    update,
} from '@/routes/panel/accounts';

export type AccountDevice = {
    id: number;
    label: string | null;
    last_used_at: string | null;
};

const MAX_DEVICES = 5;

/** Nama perangkat yang terbaca dari user agent, mis. "Chrome di Windows"; user agent lengkap ada di tooltip. */
function deviceName(ua: string | null): string {
    if (!ua) {
        return 'Perangkat tanpa nama';
    }

    const pick = (list: [RegExp, string][]) =>
        list.find(([pattern]) => pattern.test(ua))?.[1];
    const browser = pick([
        [/Edg\//, 'Edge'],
        [/OPR\/|Opera/, 'Opera'],
        [/SamsungBrowser/, 'Samsung Internet'],
        [/Firefox|FxiOS/, 'Firefox'],
        [/Chrome|CriOS/, 'Chrome'],
        [/Safari/, 'Safari'],
    ]);
    const os = pick([
        [/iPhone/, 'iPhone'],
        [/iPad/, 'iPad'],
        [/Android/, 'Android'],
        [/Windows/, 'Windows'],
        [/Mac OS X|Macintosh/, 'Mac'],
        [/Linux/, 'Linux'],
    ]);

    return [browser, os].filter(Boolean).join(' di ') || ua;
}

/**
 * Perangkat dan sandi satu akun (FR-AUTH-05, FR-AUTH-06), di dialog ubah Data siswa dan Data GTK.
 * Bawaan satu perangkat; admin menambah batas bila pengguna mengajukan perangkat lain.
 */
export function AccountSection({
    userId,
    name,
    deviceLimit,
    hasInitialPassword,
    devices: initialDevices,
    formId,
    onDeleted,
}: {
    userId: number;
    name: string;
    deviceLimit: number;
    hasInitialPassword: boolean;
    devices: AccountDevice[];
    /** Formulir data di atas: tombol simpannya diletakkan di paling bawah dialog. */
    formId?: string;
    /** Bila diisi, tampil tombol Hapus akun sejajar dengan tombol reset. */
    onDeleted?: () => void;
}) {
    const [limit, setLimit] = useState(deviceLimit);
    const [devices, setDevices] = useState(initialDevices);
    const [confirming, setConfirming] = useState<
        'devices' | 'password' | 'delete' | null
    >(null);
    const [removing, setRemoving] = useState<AccountDevice | null>(null);
    const [hasInitial, setHasInitial] = useState(hasInitialPassword);
    const keep = { preserveScroll: true, preserveState: true };

    const saveLimit = (value: number) => {
        setLimit(value);
        router.put(update.url(userId), { device_limit: value }, keep);
    };

    return (
        <section className="flex flex-col gap-3 border-t border-border pt-4">
            <h3 className="text-label-lg">Akun dan perangkat</h3>

            {devices.length ? (
                <ul className="flex flex-col gap-2">
                    {devices.map((device) => (
                        <li
                            key={device.id}
                            className="flex items-center gap-3 rounded-md border border-border bg-background px-3 py-2"
                        >
                            <Icon
                                name="smartphone"
                                className="shrink-0 text-primary"
                            />
                            <div className="min-w-0 flex-1">
                                <p
                                    className="truncate text-label-md"
                                    title={device.label ?? undefined}
                                >
                                    {deviceName(device.label)}
                                </p>
                                {device.last_used_at && (
                                    <p className="text-sm font-medium text-muted-foreground">
                                        Aktif{' '}
                                        {format(
                                            parseISO(device.last_used_at),
                                            'd MMM yyyy, HH:mm',
                                            { locale: id },
                                        )}
                                    </p>
                                )}
                            </div>
                            {/* Ikon hapus berjarak 12 px dari tepi kanan kartu, sama dengan ikon perangkat di kiri. */}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="-my-1 -mr-3 size-12 shrink-0 text-destructive hover:bg-status-pelanggaran hover:text-destructive"
                                aria-label={`Hapus ${deviceName(device.label)}`}
                                onClick={() => setRemoving(device)}
                            >
                                <Icon name="delete" />
                            </Button>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm font-medium text-muted-foreground">
                    Belum ada perangkat. Perangkat tercatat saat pengguna
                    pertama kali masuk.
                </p>
            )}

            <div className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-label-md">Batas perangkat</p>
                    <p className="text-sm font-medium text-muted-foreground">
                        Bawaan 1. Tambah bila pengguna mengajukan perangkat
                        lain.
                    </p>
                </div>
                <div className="flex shrink-0 items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="size-12"
                        aria-label="Kurangi batas perangkat"
                        disabled={limit <= 1}
                        // Batas akun uji bisa di atas 5; satu ketukan langsung kembali ke rentang yang boleh dipakai.
                        onClick={() =>
                            saveLimit(Math.min(limit - 1, MAX_DEVICES))
                        }
                    >
                        <span aria-hidden="true" className="text-xl">
                            −
                        </span>
                    </Button>
                    <span
                        className="w-6 text-center text-headline-sm tabular-nums"
                        aria-live="polite"
                    >
                        {limit}
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="size-12"
                        aria-label="Tambah batas perangkat"
                        disabled={limit >= MAX_DEVICES}
                        onClick={() => saveLimit(limit + 1)}
                    >
                        <Icon name="add" />
                    </Button>
                </div>
            </div>

            <div className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-label-md">Kata sandi</p>
                    <p className="text-sm font-medium text-muted-foreground">
                        {hasInitial
                            ? 'Masih memakai sandi awal.'
                            : 'Sudah diganti pengguna. Reset bila lupa.'}
                    </p>
                </div>
                {hasInitial && (
                    <Button
                        type="button"
                        variant="outline"
                        className="shrink-0"
                        onClick={() =>
                            router.post(showPassword.url(userId), {}, keep)
                        }
                    >
                        <Icon name="visibility" />
                        Lihat sandi
                    </Button>
                )}
            </div>

            <div
                className={cn(
                    'grid gap-2',
                    onDeleted
                        ? 'grid-cols-3 [&>button]:h-auto [&>button]:min-h-16 [&>button]:flex-col [&>button]:gap-1 [&>button]:px-2 [&>button]:py-2 [&>button]:text-center [&>button]:text-label-md [&>button]:whitespace-normal'
                        : 'min-[480px]:grid-cols-2',
                )}
            >
                <Button
                    type="button"
                    variant="outline"
                    className="border-destructive text-destructive hover:bg-status-pelanggaran hover:text-destructive"
                    disabled={!devices.length}
                    onClick={() => setConfirming('devices')}
                >
                    <Icon name="smartphone" />
                    Reset perangkat
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setConfirming('password')}
                >
                    <Icon name="lock" />
                    Reset kata sandi
                </Button>
                {onDeleted && (
                    <Button
                        type="button"
                        variant="outline"
                        className="border-destructive text-destructive hover:bg-status-pelanggaran hover:text-destructive"
                        onClick={() => setConfirming('delete')}
                    >
                        <Icon name="person_remove" />
                        Hapus akun
                    </Button>
                )}
            </div>

            <ConfirmDialog
                open={removing !== null}
                title={`Hapus ${deviceName(removing?.label ?? null)}?`}
                description="Perangkat ini tidak bisa dipakai masuk lagi sampai didaftarkan ulang."
                confirm="Hapus perangkat"
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() =>
                    removing &&
                    router.delete(destroyDevice.url([userId, removing.id]), {
                        ...keep,
                        onSuccess: () =>
                            setDevices((list) =>
                                list.filter((d) => d.id !== removing.id),
                            ),
                        onFinish: () => setRemoving(null),
                    })
                }
            />
            <ConfirmDialog
                open={confirming === 'devices'}
                title={`Reset perangkat ${name}?`}
                description="Semua perangkat terdaftar dihapus. Pengguna bisa masuk lagi dari ponsel baru."
                confirm="Reset perangkat"
                destructive
                onCancel={() => setConfirming(null)}
                onConfirm={() =>
                    router.delete(resetDevices.url(userId), {
                        ...keep,
                        onSuccess: () => setDevices([]),
                        onFinish: () => setConfirming(null),
                    })
                }
            />
            <ConfirmDialog
                open={confirming === 'password'}
                title={`Reset kata sandi ${name}?`}
                description="Sandi lama tidak berlaku lagi. Pengguna mendapat sandi awal baru."
                confirm="Reset sandi"
                onCancel={() => setConfirming(null)}
                onConfirm={() =>
                    router.put(
                        resetPassword.url(userId),
                        {},
                        {
                            ...keep,
                            onSuccess: () => setHasInitial(true),
                            onFinish: () => setConfirming(null),
                        },
                    )
                }
            />
            <ConfirmDialog
                open={confirming === 'delete'}
                title={`Hapus akun ${name}?`}
                description="Akun dan datanya dihapus permanen. Akun yang sudah punya riwayat (presensi, izin, jadwal mengajar, atau jurnal) tidak bisa dihapus; ubah statusnya menjadi Pindah/Keluar untuk siswa atau Nonaktif untuk guru."
                confirm="Hapus akun"
                destructive
                onCancel={() => setConfirming(null)}
                onConfirm={() =>
                    router.delete(destroy.url(userId), {
                        preserveScroll: true,
                        onSuccess: (page) =>
                            (page.flash as { toast?: { type?: string } })?.toast
                                ?.type !== 'error' && onDeleted?.(),
                        onFinish: () => setConfirming(null),
                    })
                }
            />
            {formId && (
                <Button form={formId} type="submit" className="w-full">
                    Simpan perubahan
                </Button>
            )}
        </section>
    );
}
