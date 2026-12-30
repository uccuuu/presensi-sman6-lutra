import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { Chip } from '@/components/user/ui';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn } from '@/lib/utils';

export type Paginated<T> = {
    data: T[];
    total: number;
    from: number | null;
    to: number | null;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

/** Tabel panel (Stitch PA-08): kartu putih, kepala abu kebiruan, baris bergaris tipis, geser samping di layar sempit. */
export function Table({
    head,
    children,
    footer,
    className,
}: {
    head: ReactNode;
    children: ReactNode;
    footer?: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'overflow-hidden rounded-lg border border-border bg-card shadow-card',
                className,
            )}
        >
            {/* relative: teks sr-only di kepala tabel tetap di dalam area gulir, tidak melebarkan halaman. */}
            <div className="relative overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="bg-background text-label-md">
                        {head}
                    </thead>
                    <tbody className="divide-y divide-border">{children}</tbody>
                </table>
            </div>
            {footer}
        </div>
    );
}

export const TH = 'px-4 py-3 whitespace-nowrap';
export const TD = 'px-4 py-3';

/** Keterangan jumlah dan tombol halaman sebelumnya/berikutnya untuk paginator Laravel. */
export function Pagination({
    page,
    noun,
}: {
    page: Paginated<unknown>;
    noun: string;
}) {
    if (!page.total) {
        return null;
    }

    const button =
        'inline-flex min-h-12 items-center justify-center rounded-md border border-input bg-card px-4 text-label-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-4 py-3">
            <p className="text-sm font-medium text-muted-foreground">
                Menampilkan {page.from}–{page.to} dari {page.total} {noun}
            </p>
            {page.last_page > 1 && (
                <div className="flex items-center gap-2">
                    {page.prev_page_url ? (
                        <Link
                            href={page.prev_page_url}
                            preserveScroll
                            className={button}
                        >
                            Sebelumnya
                        </Link>
                    ) : (
                        <span
                            className={cn(
                                button,
                                'pointer-events-none opacity-50',
                            )}
                            aria-disabled="true"
                        >
                            Sebelumnya
                        </span>
                    )}
                    <span className="inline-flex min-h-12 min-w-12 items-center justify-center rounded-md bg-primary px-3 text-label-md text-primary-foreground">
                        {page.current_page}
                    </span>
                    {page.next_page_url ? (
                        <Link
                            href={page.next_page_url}
                            preserveScroll
                            className={button}
                        >
                            Berikutnya
                        </Link>
                    ) : (
                        <span
                            className={cn(
                                button,
                                'pointer-events-none opacity-50',
                            )}
                            aria-disabled="true"
                        >
                            Berikutnya
                        </span>
                    )}
                </div>
            )}
        </div>
    );
}

type Credentials = {
    username: string;
    password: string;
    once?: boolean;
};

/**
 * Username dan sandi awal lewat flash setelah akun dibuat, sandi direset, atau sandi awal dilihat lagi.
 * Akun admin dan kepala sekolah: sandi tidak disimpan. Peran lain: sandi awal bisa dilihat lagi sampai diganti.
 */
export function CredentialsDialog() {
    const [credentials, setCredentials] = useState<Credentials | null>(null);
    const [copied, copy] = useClipboard();

    useEffect(
        () =>
            router.on('flash', (event) => {
                const data = (event as CustomEvent).detail?.flash
                    ?.credentials as Credentials | undefined;

                if (data) {
                    setCredentials(data);
                }
            }),
        [],
    );

    return (
        <Dialog
            open={credentials !== null}
            onOpenChange={(open) => !open && setCredentials(null)}
        >
            <DialogContent>
                <DialogTitle>Username dan sandi awal</DialogTitle>
                <DialogDescription>
                    {credentials?.once
                        ? 'Sandi hanya ditampilkan sekali. Pengguna bisa menggantinya sendiri di Profil.'
                        : 'Berikan ke pengguna. Sandi ini bisa dilihat lagi di dialog ubah data selama pengguna belum menggantinya.'}
                </DialogDescription>
                {credentials && (
                    <div className="flex flex-col gap-4">
                        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 rounded-md bg-background p-4">
                            <dt className="text-sm font-medium text-muted-foreground">
                                Username
                            </dt>
                            <dd className="font-mono text-base break-all">
                                {credentials.username}
                            </dd>
                            <dt className="text-sm font-medium text-muted-foreground">
                                Sandi awal
                            </dt>
                            <dd className="font-mono text-base break-all">
                                {credentials.password}
                            </dd>
                        </dl>
                        <Button
                            type="button"
                            onClick={() =>
                                copy(
                                    `Username: ${credentials.username}\nSandi awal: ${credentials.password}`,
                                )
                            }
                        >
                            <Icon name={copied ? 'check' : 'assignment'} />
                            {copied ? 'Tersalin' : 'Salin username dan sandi'}
                        </Button>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** Pencarian yang memperbarui alamat setelah pengguna berhenti mengetik. */
export function SearchInput({
    value,
    placeholder,
    onSearch,
}: {
    value: string;
    placeholder: string;
    onSearch: (value: string) => void;
}) {
    const [text, setText] = useState(value);

    useEffect(() => {
        if (text === value) {
            return;
        }

        const timer = setTimeout(() => onSearch(text), 350);

        return () => clearTimeout(timer);
    }, [text, value, onSearch]);

    return (
        <label className="relative block min-w-0 flex-1">
            <span className="sr-only">{placeholder}</span>
            <Icon
                name="search"
                className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                type="search"
                value={text}
                onChange={(event) => setText(event.target.value)}
                placeholder={placeholder}
                className="h-13 w-full rounded-md border border-input bg-background pr-4 pl-12 text-base outline-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:bg-card focus-visible:ring-1 focus-visible:ring-primary"
            />
        </label>
    );
}

type IconButtonProps = { label: string; onClick: () => void };

function IconButton({
    icon,
    label,
    className,
    onClick,
}: IconButtonProps & { icon: IconName; className: string }) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-label={label}
            className={cn(
                'inline-flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                className,
            )}
        >
            <Icon name={icon} />
        </button>
    );
}

/** Tombol ikon ubah 48 px di ujung baris tabel atau kartu. */
export function EditButton(props: IconButtonProps) {
    return (
        <IconButton
            icon="edit"
            className="text-primary hover:bg-accent"
            {...props}
        />
    );
}

/** Tombol ikon hapus 48 px; selalu diikuti ConfirmDialog. */
export function DeleteButton(props: IconButtonProps) {
    return (
        <IconButton
            icon="delete"
            className="text-destructive hover:bg-destructive/10"
            {...props}
        />
    );
}

/** Deretan tombol tindakan di atas tabel: bertumpuk di HP kecil, dua kolom di HP, sebaris mulai tablet. */
export function Toolbar({ children }: { children: ReactNode }) {
    return (
        <div className="grid gap-3 min-[380px]:grid-cols-2 min-[600px]:flex min-[600px]:flex-wrap max-[599px]:[&>*]:gap-1.5 max-[599px]:[&>*]:px-2 max-[599px]:[&>*]:text-label-md min-[380px]:[&>*:last-child:nth-child(odd)]:col-span-2">
            {children}
        </div>
    );
}

/** Pasangan tombol Batal dan Simpan di kaki formulir dialog. */
export function FormActions({
    processing,
    onCancel,
    label = 'Simpan',
}: {
    processing: boolean;
    onCancel: () => void;
    label?: string;
}) {
    return (
        <div className="grid grid-cols-2 gap-3">
            <Button type="button" variant="outline" onClick={onCancel}>
                Batal
            </Button>
            <Button disabled={processing}>
                {processing && <Spinner />}
                {label}
            </Button>
        </div>
    );
}

/** Dialog konfirmasi untuk tindakan yang tidak bisa dibatalkan (reset perangkat, reset sandi). */
export function ConfirmDialog({
    open,
    title,
    description,
    confirm,
    destructive = false,
    onConfirm,
    onCancel,
}: {
    open: boolean;
    title: string;
    description: string;
    confirm: string;
    destructive?: boolean;
    onConfirm: () => void;
    onCancel: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={(value) => !value && onCancel()}>
            <DialogContent size="sm">
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <div className="grid grid-cols-2 gap-3">
                    <Button type="button" variant="outline" onClick={onCancel}>
                        Batal
                    </Button>
                    <Button
                        type="button"
                        variant={destructive ? 'destructive' : 'default'}
                        onClick={onConfirm}
                    >
                        {confirm}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

export const ROLE_LABELS: Record<string, string> = {
    super_admin: 'Super Admin',
    admin: 'Admin',
    kepala_sekolah: 'Kepala Sekolah',
    guru: 'Guru',
    wali_kelas: 'Wali kelas',
    pembina: 'Pembina',
    pegawai: 'Tenaga kependidikan',
    siswa: 'Siswa',
};

export type SessionState = 'terjadwal' | 'dibuka' | 'selesai';

const SESSION_STATES: Record<
    SessionState,
    ['perhatian' | 'hadir' | 'keterangan', IconName, string]
> = {
    terjadwal: ['perhatian', 'schedule', 'Terjadwal'],
    dibuka: ['hadir', 'check_circle', 'Dibuka'],
    selesai: ['keterangan', 'event', 'Selesai'],
};

/** Status sesi kelas kegiatan (Stitch PA-14 dan PA-01). */
export function SessionChip({ state }: { state: SessionState }) {
    const [tone, icon, label] = SESSION_STATES[state];

    return <Chip tone={tone} icon={icon} label={label} />;
}

export function ActiveChip({ active }: { active: boolean }) {
    return active ? (
        <Chip tone="hadir" icon="check_circle" label="Aktif" />
    ) : (
        <Chip tone="netral" icon="schedule" label="Nonaktif" />
    );
}

export const ACTIVITY_TYPES = {
    ekstrakurikuler: 'Ekstrakurikuler',
    kokurikuler: 'Kokurikuler',
};

/** Muat ulang halaman daftar dengan saringan baru; nilai kosong tidak ikut di alamat. */
export function applyFilters(url: string, filters: Record<string, unknown>) {
    router.get(
        url,
        Object.fromEntries(
            Object.entries(filters).filter(([, value]) => value),
        ) as Record<string, string>,
        { preserveState: true, replace: true },
    );
}
