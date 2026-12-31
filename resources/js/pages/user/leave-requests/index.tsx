import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { ConfirmDialog } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import {
    EmptyState,
    LEAVE_LABELS,
    StatusChip,
    dateRange,
} from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { beranda } from '@/routes';
import { create, destroy, edit } from '@/routes/leave-requests';

type LeaveRequest = {
    id: number;
    type: 'izin' | 'sakit' | 'dinas_luar' | 'cepat_pulang';
    starts_on: string;
    ends_on: string;
    reason: string;
    status: 'menunggu' | 'disetujui' | 'ditolak';
    rejection_reason: string | null;
};

/** Daftar pengajuan milik pengguna (PU-08). */
export default function LeaveRequests({
    requests,
}: {
    requests: LeaveRequest[];
}) {
    const [cancelling, setCancelling] = useState<LeaveRequest | null>(null);

    return (
        <UserLayout title="Pengajuan" back={beranda.url()}>
            <Button asChild className="w-full md:w-auto md:self-start">
                <Link href={create.url()}>
                    <Icon name="add" />
                    Buat pengajuan
                </Link>
            </Button>

            {requests.length === 0 ? (
                <EmptyState
                    title="Belum ada pengajuan"
                    description="Ajukan izin, sakit, atau cepat pulang bila tidak bisa hadir penuh."
                />
            ) : (
                <ul className="grid grid-cols-1 gap-2 lg:grid-cols-2 lg:items-start">
                    {requests.map((request) => (
                        <li
                            key={request.id}
                            className="rounded-lg border border-border bg-card p-4 shadow-card"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="text-label-lg">
                                        {LEAVE_LABELS[request.type]}
                                    </p>
                                    <p className="text-sm font-medium text-muted-foreground">
                                        {dateRange(
                                            request.starts_on,
                                            request.ends_on,
                                        )}
                                    </p>
                                </div>
                                <StatusChip status={request.status} />
                            </div>
                            <p className="mt-2 text-base">{request.reason}</p>
                            {request.status === 'ditolak' &&
                                request.rejection_reason && (
                                    <p className="mt-2 rounded-md bg-status-pelanggaran px-3 py-2 text-sm font-medium text-on-status-pelanggaran">
                                        Alasan penolakan:{' '}
                                        {request.rejection_reason}
                                    </p>
                                )}
                            {request.status === 'menunggu' && (
                                <div className="mt-3 grid grid-cols-2 gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setCancelling(request)}
                                    >
                                        Batalkan
                                    </Button>
                                    <Button asChild variant="outline">
                                        <Link href={edit.url(request.id)}>
                                            <Icon name="edit" />
                                            Ubah
                                        </Link>
                                    </Button>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <ConfirmDialog
                open={cancelling !== null}
                title="Batalkan pengajuan ini?"
                description={
                    cancelling
                        ? `${LEAVE_LABELS[cancelling.type]} ${dateRange(cancelling.starts_on, cancelling.ends_on)} dihapus dan tidak diperiksa lagi.`
                        : ''
                }
                confirm="Ya, batalkan"
                cancel="Kembali"
                destructive
                onCancel={() => setCancelling(null)}
                onConfirm={() => {
                    if (cancelling) {
                        router.delete(destroy.url(cancelling.id), {
                            preserveScroll: true,
                        });
                    }

                    setCancelling(null);
                }}
            />
        </UserLayout>
    );
}
