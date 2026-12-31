import { Form, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/user/form';
import {
    EmptyState,
    LEAVE_LABELS,
    StatusChip,
    dateRange,
} from '@/components/user/ui';
import { UserAvatar } from '@/components/user/user-avatar';
import { cn } from '@/lib/utils';
import { approve, attachment, reject } from '@/routes/leave-requests';

export type ApprovalRequest = {
    id: number;
    /** Waktu ubah terakhir: keputusan ditolak server bila isinya sudah berubah sejak halaman ini dibuka. */
    version: number;
    name: string;
    avatar: string | null;
    /** Peran pengaju (Guru/Pegawai) di panel admin; kosong untuk siswa. */
    role?: string;
    /** Wali kelas siswa, di panel admin. */
    homeroom?: string | null;
    type: 'izin' | 'sakit' | 'cepat_pulang' | 'dinas_luar';
    starts_on: string;
    ends_on: string;
    reason: string;
    has_attachment: boolean;
    rejection_reason: string | null;
};

export type ApprovalStatus = 'menunggu' | 'disetujui' | 'ditolak';

const TABS: [ApprovalStatus, string][] = [
    ['menunggu', 'Menunggu'],
    ['disetujui', 'Disetujui'],
    ['ditolak', 'Ditolak'],
];

export function ApprovalTabs({
    status,
    href,
}: {
    status: ApprovalStatus;
    href: (status: ApprovalStatus) => string;
}) {
    return (
        <LinkTabs
            label="Status pengajuan"
            value={status}
            tabs={TABS}
            href={href}
        />
    );
}

/** Tab berupa tautan; angka di belakang label = yang masih menunggu. */
export function LinkTabs<T extends string>({
    label,
    value,
    tabs,
    href,
}: {
    label: string;
    value: T;
    tabs: [T, string, number?][];
    href: (value: T) => string;
}) {
    return (
        <nav
            aria-label={label}
            className="grid auto-cols-fr grid-flow-col gap-1 rounded-md bg-card p-1 shadow-card md:max-w-md"
        >
            {tabs.map(([tab, text, count]) => (
                <Link
                    key={tab}
                    href={href(tab)}
                    aria-current={value === tab ? 'page' : undefined}
                    className={cn(
                        'flex min-h-12 items-center justify-center rounded-sm px-1 text-center text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        value === tab
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {text}
                    {count ? ` (${count})` : ''}
                </Link>
            ))}
        </nav>
    );
}

/** Kartu pengajuan dengan Setujui/Tolak dan dialog alasan penolakan (PU-17 dan PA-15). */
export function ApprovalList({
    status,
    requests,
    attachmentLabel,
}: {
    status: ApprovalStatus;
    requests: ApprovalRequest[];
    attachmentLabel: string;
}) {
    const [rejecting, setRejecting] = useState<ApprovalRequest | null>(null);
    const [busy, setBusy] = useState<number | null>(null);

    return (
        <>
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
                                        {item.role ? `${item.role} · ` : ''}
                                        {LEAVE_LABELS[item.type]} ·{' '}
                                        {dateRange(
                                            item.starts_on,
                                            item.ends_on,
                                        )}
                                    </p>
                                    {item.homeroom && (
                                        <p className="text-sm font-medium text-muted-foreground">
                                            Wali kelas: {item.homeroom}
                                        </p>
                                    )}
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
                                        {attachmentLabel}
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
                                                { version: item.version },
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
                        Alasan penolakan dikirim ke pengaju.
                    </DialogDescription>
                    {rejecting && (
                        <Form
                            {...reject.form(rejecting.id)}
                            transform={(data) => ({
                                ...data,
                                version: rejecting.version,
                            })}
                            onSuccess={() => setRejecting(null)}
                            className="flex flex-col gap-4 text-left"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Field
                                        id="rejection_reason"
                                        label="Alasan penolakan"
                                        error={errors.rejection_reason}
                                    >
                                        <Textarea
                                            id="rejection_reason"
                                            name="rejection_reason"
                                            rows={3}
                                            maxLength={500}
                                            required
                                            placeholder="Contoh: foto surat belum terbaca jelas"
                                        />
                                    </Field>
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
        </>
    );
}
