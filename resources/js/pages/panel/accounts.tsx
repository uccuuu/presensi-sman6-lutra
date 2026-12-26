import { router } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Icon } from '@/components/icon';
import {
    ConfirmDialog,
    CredentialsDialog,
    Pagination,
    ROLE_LABELS,
    SearchInput,
} from '@/components/panel/ui';
import type { Paginated } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import { Chip, EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import {
    index,
    resetDevices,
    resetPassword,
    update,
} from '@/routes/panel/accounts';

type Account = {
    id: number;
    name: string;
    username: string;
    roles: string[];
    is_active: boolean;
    device_limit: number;
    devices: {
        id: number;
        label: string | null;
        last_used_at: string | null;
    }[];
};

const MAX_DEVICES = 5;

/** Akun dan perangkat (PA-10, FR-AUTH-03, FR-AUTH-06). */
export default function Accounts({
    users,
    filters,
}: {
    users: Paginated<Account>;
    filters: { q: string | null };
}) {
    const [selectedId, setSelectedId] = useState<number | null>(
        users.data[0]?.id ?? null,
    );
    const selected =
        users.data.find((user) => user.id === selectedId) ??
        users.data[0] ??
        null;
    const detail = useRef<HTMLDivElement>(null);
    const search = useCallback(
        (q: string) =>
            router.get(index.url(), q ? { q } : {}, {
                preserveState: true,
                replace: true,
            }),
        [],
    );

    return (
        <UserLayout title="Akun dan perangkat" panel>
            <div className="grid items-start gap-4 min-[1100px]:grid-cols-[3fr_2fr]">
                <div className="flex min-w-0 flex-col gap-4">
                    <Panel>
                        <SearchInput
                            value={filters.q ?? ''}
                            placeholder="Cari nama atau username"
                            onSearch={search}
                        />
                    </Panel>
                    {users.total === 0 ? (
                        <EmptyState
                            title="Akun tidak ditemukan"
                            description="Coba kata kunci lain."
                        />
                    ) : (
                        <div className="overflow-hidden rounded-lg border border-border bg-card shadow-card">
                            <div
                                aria-hidden="true"
                                className="hidden grid-cols-[2fr_1.2fr_1fr] gap-3 bg-background px-4 py-3 text-label-md min-[600px]:grid"
                            >
                                <span>Nama</span>
                                <span>Peran</span>
                                <span>Perangkat</span>
                            </div>
                            <ul className="divide-y divide-border">
                                {users.data.map((user) => (
                                    <li key={user.id}>
                                        <button
                                            type="button"
                                            aria-pressed={
                                                selected?.id === user.id
                                            }
                                            onClick={() => {
                                                setSelectedId(user.id);
                                                // Ponsel dan tablet: rincian ada di bawah daftar.
                                                if (window.innerWidth < 1100) {
                                                    detail.current?.scrollIntoView(
                                                        {
                                                            behavior: 'smooth',
                                                            block: 'start',
                                                        },
                                                    );
                                                }
                                            }}
                                            className={cn(
                                                'grid min-h-14 w-full cursor-pointer grid-cols-1 gap-1 px-4 py-3 text-left hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset min-[600px]:grid-cols-[2fr_1.2fr_1fr] min-[600px]:items-center min-[600px]:gap-3',
                                                selected?.id === user.id &&
                                                    'bg-accent',
                                            )}
                                        >
                                            <span className="min-w-0">
                                                <span className="block truncate text-base font-medium">
                                                    {user.name}
                                                </span>
                                                <span className="block truncate text-sm font-medium text-muted-foreground">
                                                    {user.username}
                                                </span>
                                            </span>
                                            <span className="flex flex-wrap gap-1">
                                                {user.roles.map((role) => (
                                                    <Chip
                                                        key={role}
                                                        tone="keterangan"
                                                        label={
                                                            ROLE_LABELS[role] ??
                                                            role
                                                        }
                                                    />
                                                ))}
                                                {!user.is_active && (
                                                    <Chip
                                                        tone="netral"
                                                        label="Nonaktif"
                                                    />
                                                )}
                                            </span>
                                            <span className="text-sm font-medium text-muted-foreground">
                                                Perangkat {user.devices.length}{' '}
                                                dari {user.device_limit}
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                            <Pagination page={users} noun="akun" />
                        </div>
                    )}
                </div>

                <div
                    ref={detail}
                    className="scroll-mt-20 min-[1100px]:sticky min-[1100px]:top-20"
                >
                    {selected && (
                        <AccountDetail key={selected.id} user={selected} />
                    )}
                </div>
            </div>
            <CredentialsDialog />
        </UserLayout>
    );
}

function AccountDetail({ user }: { user: Account }) {
    const [limit, setLimit] = useState(user.device_limit);
    const [confirming, setConfirming] = useState<'devices' | 'password' | null>(
        null,
    );

    useEffect(() => setLimit(user.device_limit), [user.device_limit]);

    const saveLimit = (value: number) => {
        setLimit(value);
        router.put(
            update.url(user.id),
            { device_limit: value },
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <Panel>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="truncate text-headline-sm">{user.name}</h2>
                    <p className="truncate text-sm font-medium text-muted-foreground">
                        {user.username}
                    </p>
                </div>
                <div className="flex flex-wrap justify-end gap-1">
                    {user.roles.map((role) => (
                        <Chip
                            key={role}
                            tone="keterangan"
                            label={ROLE_LABELS[role] ?? role}
                        />
                    ))}
                </div>
            </div>

            <h3 className="mt-5 text-label-lg">Perangkat terdaftar</h3>
            {user.devices.length ? (
                <ul className="mt-2 flex flex-col gap-2">
                    {user.devices.map((device) => (
                        <li
                            key={device.id}
                            className="flex items-center gap-3 rounded-md border border-border bg-background px-3 py-3"
                        >
                            <Icon name="smartphone" className="text-primary" />
                            <div className="min-w-0">
                                <p className="truncate text-label-md">
                                    {device.label ?? 'Perangkat tanpa nama'}
                                </p>
                                {device.last_used_at && (
                                    <p className="text-sm font-medium text-muted-foreground">
                                        Aktif{' '}
                                        {format(
                                            parseISO(device.last_used_at),
                                            'd MMM yyyy, HH.mm',
                                            { locale: id },
                                        )}
                                    </p>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="mt-2 text-sm font-medium text-muted-foreground">
                    Belum ada perangkat. Perangkat tercatat saat pengguna
                    pertama kali masuk.
                </p>
            )}

            <div className="mt-5 flex items-center justify-between gap-3 border-t border-border pt-4">
                <div>
                    <p className="text-label-md">Batas perangkat</p>
                    <p className="text-sm font-medium text-muted-foreground">
                        Jumlah maksimal ponsel aktif
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="size-12"
                        aria-label="Kurangi batas perangkat"
                        disabled={limit <= 1}
                        onClick={() => saveLimit(limit - 1)}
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

            <div className="mt-5 flex flex-col gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-12 border-destructive text-destructive hover:bg-status-pelanggaran hover:text-destructive"
                    disabled={!user.devices.length}
                    onClick={() => setConfirming('devices')}
                >
                    <Icon name="smartphone" />
                    Reset perangkat
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-12"
                    onClick={() => setConfirming('password')}
                >
                    <Icon name="lock" />
                    Reset kata sandi
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    className="min-h-12"
                    onClick={() =>
                        router.put(
                            update.url(user.id),
                            { is_active: !user.is_active },
                            { preserveScroll: true, preserveState: true },
                        )
                    }
                >
                    <Icon
                        name={
                            user.is_active
                                ? 'do_not_disturb_on'
                                : 'check_circle'
                        }
                    />
                    {user.is_active ? 'Nonaktifkan akun' : 'Aktifkan akun'}
                </Button>
            </div>

            <ConfirmDialog
                open={confirming === 'devices'}
                title={`Reset perangkat ${user.name}?`}
                description="Semua perangkat terdaftar dihapus. Pengguna bisa masuk lagi dari ponsel baru."
                confirm="Reset perangkat"
                destructive
                onCancel={() => setConfirming(null)}
                onConfirm={() =>
                    router.delete(resetDevices.url(user.id), {
                        preserveScroll: true,
                        preserveState: true,
                        onFinish: () => setConfirming(null),
                    })
                }
            />
            <ConfirmDialog
                open={confirming === 'password'}
                title={`Reset kata sandi ${user.name}?`}
                description="Sandi lama tidak berlaku lagi. Sandi awal baru ditampilkan sekali dan wajib diganti saat masuk."
                confirm="Reset sandi"
                onCancel={() => setConfirming(null)}
                onConfirm={() =>
                    router.put(
                        resetPassword.url(user.id),
                        {},
                        {
                            preserveScroll: true,
                            preserveState: true,
                            onFinish: () => setConfirming(null),
                        },
                    )
                }
            />
        </Panel>
    );
}
