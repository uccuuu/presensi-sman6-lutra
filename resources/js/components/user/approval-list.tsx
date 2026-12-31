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
    initialSubstitutes,
    SubstituteFields,
    substitutePayload,
} from '@/components/user/substitute-fields';
import type {
    ClassLeft,
    TeacherOption,
} from '@/components/user/substitute-fields';
import {
    EmptyState,
    LEAVE_LABELS,
    StatusChip,
    dateRange,
} from '@/components/user/ui';
import { UserAvatar } from '@/components/user/user-avatar';
import { cn } from '@/lib/utils';
import {
    approve,
    attachment,
    reject,
    substitute,
} from '@/routes/leave-requests';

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
    /** Pengajuan guru di panel admin: id gurunya dan kelas yang ditinggal. */
    teacher_id?: number | null;
    classes?: ClassLeft[];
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
    teachers = [],
}: {
    status: ApprovalStatus;
    requests: ApprovalRequest[];
    attachmentLabel: string;
    /** Pilihan guru pengganti, di panel admin. */
    teachers?: TeacherOption[];
}) {
    const [rejecting, setRejecting] = useState<ApprovalRequest | null>(null);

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
                        <ApprovalCard
                            key={`${item.id}-${item.version}`}
                            item={item}
                            status={status}
                            attachmentLabel={attachmentLabel}
                            teachers={teachers}
                            onReject={() => setRejecting(item)}
                        />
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

function ApprovalCard({
    item,
    status,
    attachmentLabel,
    teachers,
    onReject,
}: {
    item: ApprovalRequest;
    status: ApprovalStatus;
    attachmentLabel: string;
    teachers: TeacherOption[];
    onReject: () => void;
}) {
    const [busy, setBusy] = useState(false);
    const classes = item.classes ?? [];
    const [substitutes, setSubstitutes] = useState(() =>
        initialSubstitutes(classes),
    );
    const payload = substitutePayload(classes, substitutes);
    const send = (
        url: string,
        data: { version?: number; substitutes?: typeof payload },
    ) =>
        router.put(url, data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });

    return (
        <li className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card">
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
                        {dateRange(item.starts_on, item.ends_on)}
                    </p>
                    {item.homeroom && (
                        <p className="text-sm font-medium text-muted-foreground">
                            Wali kelas: {item.homeroom}
                        </p>
                    )}
                </div>
                <StatusChip
                    status={status === 'menunggu' ? item.type : status}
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
                    <Icon name="description" className="text-primary" />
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
            {classes.length > 0 && (
                <details
                    open={status === 'menunggu'}
                    className="group rounded-md border border-border"
                >
                    <summary className="flex min-h-12 cursor-pointer items-center gap-2 rounded-md px-3 text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                        <span className="flex-1">Guru pengganti</span>
                        <span className="text-sm font-medium text-muted-foreground">
                            {payload.length} dari {classes.length} kelas
                        </span>
                        <Icon
                            name="chevron_right"
                            className="transition-transform group-open:rotate-90"
                        />
                    </summary>
                    <div className="flex flex-col gap-3 border-t border-border p-3">
                        <SubstituteFields
                            idPrefix={`ganti-${item.id}`}
                            rows={classes}
                            teachers={teachers.filter(
                                (teacher) => teacher.id !== item.teacher_id,
                            )}
                            value={substitutes}
                            onChange={setSubstitutes}
                        />
                        {status === 'disetujui' && (
                            <Button
                                variant="outline"
                                disabled={busy}
                                onClick={() =>
                                    send(substitute.url(item.id), {
                                        substitutes: payload,
                                    })
                                }
                            >
                                {busy && <Spinner />}
                                Simpan guru pengganti
                            </Button>
                        )}
                    </div>
                </details>
            )}
            {status === 'menunggu' && (
                <div className="grid grid-cols-2 gap-2">
                    <Button
                        variant="outline"
                        onClick={onReject}
                        disabled={busy}
                    >
                        Tolak
                    </Button>
                    <Button
                        disabled={busy}
                        onClick={() =>
                            send(approve.url(item.id), {
                                version: item.version,
                                ...(classes.length > 0 && {
                                    substitutes: payload,
                                }),
                            })
                        }
                    >
                        {busy && <Spinner />}
                        Setujui
                    </Button>
                </div>
            )}
        </li>
    );
}
