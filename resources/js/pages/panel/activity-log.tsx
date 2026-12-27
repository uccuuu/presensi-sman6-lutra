import { router } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { Pagination, Table, TD, TH } from '@/components/panel/ui';
import type { Paginated } from '@/components/panel/ui';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/user/form';
import { Chip, EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { index } from '@/routes/panel/activity-log';

type Log = {
    id: number;
    at: string | null;
    user: string | null;
    kind: string | null;
    description: string;
};
type Filters = {
    pengguna?: number | null;
    jenis?: string | null;
    tanggal?: string | null;
};

const KINDS: Record<string, string> = {
    akun: 'Akun',
    area: 'Area absensi',
    kelas: 'Kelas dan jadwal',
    koreksi: 'Koreksi presensi',
    pengaturan: 'Pengaturan',
    presensi: 'Presensi',
};
const kindLabel = (kind: string | null) => (kind ? (KINDS[kind] ?? kind) : '-');
const when = (at: string | null) =>
    at ? format(parseISO(at), 'd MMM yyyy, HH.mm', { locale: id }) : '-';

/** Riwayat aktivitas, hanya baca (PA-16, NFR-SEC-03). */
export default function ActivityLog({
    logs,
    filters,
    kinds,
    users,
}: {
    logs: Paginated<Log>;
    filters: Filters;
    kinds: string[];
    users: { id: number; name: string }[];
}) {
    const go = (changes: Partial<Filters>) =>
        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries({ ...filters, ...changes }).filter(
                    ([, value]) => value,
                ),
            ),
            { preserveState: true, replace: true },
        );

    return (
        <UserLayout title="Riwayat aktivitas" panel>
            <Panel>
                <div className="grid gap-3 min-[600px]:grid-cols-3">
                    <div className="grid gap-2">
                        <Label htmlFor="pengguna">Pengguna</Label>
                        <Select
                            id="pengguna"
                            value={filters.pengguna ?? ''}
                            onChange={(event) =>
                                go({
                                    pengguna:
                                        Number(event.target.value) || null,
                                })
                            }
                        >
                            <option value="">Semua pengguna</option>
                            {users.map((user) => (
                                <option key={user.id} value={user.id}>
                                    {user.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="jenis">Jenis aktivitas</Label>
                        <Select
                            id="jenis"
                            value={filters.jenis ?? ''}
                            onChange={(event) =>
                                go({ jenis: event.target.value || null })
                            }
                        >
                            <option value="">Semua jenis</option>
                            {kinds.map((kind) => (
                                <option key={kind} value={kind}>
                                    {kindLabel(kind)}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="tanggal">Tanggal</Label>
                        <Input
                            id="tanggal"
                            type="date"
                            value={filters.tanggal ?? ''}
                            className="h-13"
                            onChange={(event) =>
                                go({ tanggal: event.target.value || null })
                            }
                        />
                    </div>
                </div>
            </Panel>

            {logs.total === 0 ? (
                <EmptyState
                    title="Belum ada aktivitas"
                    description="Tidak ada catatan pada pilihan ini."
                />
            ) : (
                <>
                    <ul className="flex flex-col gap-2 min-[840px]:hidden">
                        {logs.data.map((log) => (
                            <li
                                key={log.id}
                                className="rounded-lg border border-border bg-card p-4 shadow-card"
                            >
                                <div className="flex flex-wrap items-center gap-2">
                                    <Chip
                                        tone="keterangan"
                                        label={kindLabel(log.kind)}
                                    />
                                    <span className="text-sm font-medium text-muted-foreground">
                                        {when(log.at)}
                                    </span>
                                </div>
                                <p className="mt-2 text-base">
                                    {log.description}
                                </p>
                                <p className="text-sm font-medium text-muted-foreground">
                                    oleh {log.user ?? 'sistem'}
                                </p>
                            </li>
                        ))}
                        <li className="overflow-hidden rounded-lg border border-border bg-card shadow-card">
                            <Pagination page={logs} noun="aktivitas" />
                        </li>
                    </ul>
                    <Table
                        className="hidden min-[840px]:block"
                        head={
                            <tr>
                                <th className={TH}>Waktu</th>
                                <th className={TH}>Pengguna</th>
                                <th className={TH}>Aktivitas</th>
                                <th className={TH}>Detail</th>
                            </tr>
                        }
                        footer={<Pagination page={logs} noun="aktivitas" />}
                    >
                        {logs.data.map((log) => (
                            <tr key={log.id}>
                                <td className={cn(TD, 'whitespace-nowrap')}>
                                    {when(log.at)}
                                </td>
                                <td className={TD}>{log.user ?? 'Sistem'}</td>
                                <td className={TD}>
                                    <Chip
                                        tone="keterangan"
                                        label={kindLabel(log.kind)}
                                    />
                                </td>
                                <td className={cn(TD, 'text-base')}>
                                    {log.description}
                                </td>
                            </tr>
                        ))}
                    </Table>
                </>
            )}
        </UserLayout>
    );
}
