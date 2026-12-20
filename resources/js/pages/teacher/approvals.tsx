import { Form, Link, router } from '@inertiajs/react';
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
import { Textarea } from '@/components/user/form';
import { UserAvatar } from '@/components/user/user-avatar';
import { dateRange, EmptyState, StatusChip } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { homeroom } from '@/routes';
import { approvals } from '@/routes/homeroom';
import { approve, attachment, reject } from '@/routes/leave-requests';

type Request = {
    id: number;
    name: string;
    avatar: string | null;
    type: 'izin' | 'sakit' | 'cepat_pulang' | 'dinas_luar';
    starts_on: string;
    ends_on: string;
    reason: string;
    has_attachment: boolean;
    rejection_reason: string | null;
};

const TABS: [Status, string][] = [
    ['menunggu', 'Menunggu'],
    ['disetujui', 'Disetujui'],
    ['ditolak', 'Ditolak'],
];
type Status = 'menunggu' | 'disetujui' | 'ditolak';
const LABELS = {
    izin: 'Izin',
    sakit: 'Sakit',
    cepat_pulang: 'Cepat pulang',
    dinas_luar: 'Dinas luar',
};

/** Persetujuan pengajuan siswa perwalian (PU-17, FR-REQ-03, FR-REQ-04). */
export default function Approvals({
    status,
    requests,
}: {
    status: Status;
    requests: Request[];
}) {
    const [rejecting, setRejecting] = useState<Request | null>(null);
    const [busy, setBusy] = useState<number | null>(null);

    return (
        <UserLayout title="Persetujuan pengajuan" back={homeroom.url()}>
            <nav
                aria-label="Status pengajuan"
                className="grid grid-cols-3 gap-1 rounded-md bg-card p-1 shadow-card md:max-w-md"
            >
                {TABS.map(([value, label]) => (
                    <Link
                        key={value}
                        href={approvals.url({
                            query:
                                value === 'menunggu' ? {} : { status: value },
                        })}
                        aria-current={status === value ? 'page' : undefined}
                        className={cn(
                            'flex min-h-12 items-center justify-center rounded-sm text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            status === value
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {label}
                    </Link>
                ))}
            </nav>

            {requests.length === 0 ? (
                <EmptyState
                    title="Tidak ada pengajuan"
                    description={
                        status === 'menunggu'
                            ? 'Semua pengajuan sudah diputuskan.'
                            : undefined
                    }
                />
            ) : (
                <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2 lg:items-start">
                    {requests.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <UserAvatar
                                    name={item.name}
                                    src={item.avatar}
                                    className="size-11 text-label-lg"
                                />
                                <div className="min-w-0 flex-1">
                                    <p className="text-label-lg">{item.name}</p>
                                    <p className="text-sm font-medium text-muted-foreground">
                                        {LABELS[item.type]} ·{' '}
                                        {dateRange(
                                            item.starts_on,
                                            item.ends_on,
                                        )}
                                    </p>
                                </div>
                                <StatusChip
                                    status={
                                        status === 'menunggu'
                                            ? item.type
                                            : status
                                    }
                                />
                            </div>
                            <p className="text-base">{item.reason}</p>
                            {item.has_attachment && (
                                <a
                                    href={attachment.url(item.id)}
                                    target="_blank"
                                    rel="noopener"
                                    className="flex min-h-12 items-center gap-3 rounded-md border border-border px-3 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    <Icon
                                        name="description"
                                        className="text-primary"
                                    />
                                    <span className="flex-1 text-label-md">
                                        Surat orang tua
                                    </span>
                                    <span className="text-label-md text-primary">
                                        Lihat surat
                                    </span>
                                </a>
                            )}
                            {item.rejection_reason && (
                                <p className="rounded-md bg-status-pelanggaran px-3 py-2 text-sm font-medium text-on-status-pelanggaran">
                                    Alasan penolakan: {item.rejection_reason}
                                </p>
                            )}
                            {status === 'menunggu' && (
                                <div className="grid grid-cols-2 gap-2">
                                    <Button
                                        variant="outline"
                                        onClick={() => setRejecting(item)}
                                        disabled={busy === item.id}
                                    >
                                        Tolak
                                    </Button>
                                    <Button
                                        disabled={busy === item.id}
                                        onClick={() =>
                                            router.put(
                                                approve.url(item.id),
                                                {},
                                                {
                                                    preserveScroll: true,
                                                    onStart: () =>
                                                        setBusy(item.id),
                                                    onFinish: () =>
                                                        setBusy(null),
                                                },
                                            )
                                        }
                                    >
                                        {busy === item.id && <Spinner />}
                                        Setujui
                                    </Button>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            <Dialog
                open={rejecting !== null}
                onOpenChange={(open) => !open && setRejecting(null)}
            >
                <DialogContent>
                    <DialogTitle>
                        Tolak pengajuan {rejecting?.name}?
                    </DialogTitle>
                    <DialogDescription>
                        Alasan penolakan dikirim ke siswa.
                    </DialogDescription>
                    {rejecting && (
                        <Form
                            {...reject.form(rejecting.id)}
                            onSuccess={() => setRejecting(null)}
                            className="flex flex-col gap-4 text-left"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="rejection_reason">
                                            Alasan penolakan
                                        </Label>
                                        <Textarea
                                            id="rejection_reason"
                                            name="rejection_reason"
                                            rows={3}
                                            maxLength={500}
                                            required
                                            placeholder="Contoh: foto surat belum terbaca jelas"
                                        />
                                        <InputError
                                            message={errors.rejection_reason}
                                        />
                                    </div>
                                    <Button
                                        variant="destructive"
                                        disabled={processing}
                                        className="w-full"
                                    >
                                        {processing && <Spinner />}
                                        Tolak pengajuan
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </DialogContent>
            </Dialog>
        </UserLayout>
    );
}
