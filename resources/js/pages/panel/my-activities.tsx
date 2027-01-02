import { Form, Link, router } from '@inertiajs/react';
import { format } from 'date-fns';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import {
    ACTIVITY_TYPES,
    EditButton,
    SessionChip,
    TD,
    TH,
    Table,
} from '@/components/panel/ui';
import type { SessionState } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Segmented, Select, Textarea } from '@/components/user/form';
import {
    Chip,
    EmptyState,
    longDate,
    Panel,
    StatusChip,
    MethodChip,
} from '@/components/user/ui';
import type { AttendanceMethod } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { activity as correctActivity } from '@/routes/corrections';
import { index } from '@/routes/panel/my-activities';
import { attendance as reportUrl } from '@/routes/panel/reports';

type Session = {
    id: number;
    date: string;
    starts_at: string;
    ends_at: string;
    state: SessionState;
    present: number;
};
type Row = {
    student_id: number;
    name: string;
    class: string | null;
    status: 'hadir' | 'izin' | 'sakit' | 'alpa' | null;
    time: string | null;
    method: AttendanceMethod;
};
type Activity = {
    id: number;
    name: string;
    type: 'ekstrakurikuler' | 'kokurikuler';
    members_count: number;
};

/** Kegiatan saya untuk pembina (PA-01, FR-ACT-04). */
export default function MyActivities({
    activities,
    selected,
    sessions,
    session,
    attendance,
}: {
    activities: Activity[];
    selected: number | null;
    sessions: Session[];
    session: Session | null;
    attendance: Row[];
}) {
    const [correcting, setCorrecting] = useState<Row | null>(null);
    const current = activities.find((activity) => activity.id === selected);

    if (!current) {
        return (
            <UserLayout title="Kegiatan saya" panel>
                <EmptyState
                    figure="siswa"
                    title="Belum ada kegiatan"
                    description="Admin sekolah belum menunjuk Anda sebagai pembina kelas kegiatan."
                />
            </UserLayout>
        );
    }

    const recap = reportUrl.url({
        query: {
            group: 'kegiatan',
            activity_id: current.id,
            from: format(new Date(), 'yyyy-MM-01'),
            to: format(new Date(), 'yyyy-MM-dd'),
            format: 'xlsx',
        },
    });
    const link = (query: Record<string, number>) =>
        index.url({ query: { kegiatan: current.id, ...query } });

    return (
        <UserLayout title="Kegiatan saya" panel>
            <Panel>
                <div className="flex flex-col gap-3 min-[600px]:flex-row min-[600px]:items-center min-[600px]:justify-between">
                    <div className="flex min-w-0 items-center gap-3">
                        <span className="inline-flex size-12 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                            <Icon name="groups" />
                        </span>
                        <div className="min-w-0">
                            <h2 className="truncate text-headline-sm">
                                {current.name}
                            </h2>
                            <p className="text-sm font-medium text-muted-foreground">
                                {ACTIVITY_TYPES[current.type]} ·{' '}
                                {current.members_count} anggota
                            </p>
                        </div>
                    </div>
                    <Button asChild variant="outline">
                        <a href={recap}>
                            <Icon name="download" />
                            Unduh rekap bulan ini
                        </a>
                    </Button>
                </div>
                {activities.length > 1 && (
                    <div className="mt-4 grid gap-2 border-t border-border pt-4 min-[600px]:max-w-sm">
                        <Label htmlFor="activity">
                            Kegiatan lain yang Anda bina
                        </Label>
                        <Select
                            id="activity"
                            value={current.id}
                            onChange={(event) =>
                                router.get(
                                    index.url({
                                        query: { kegiatan: event.target.value },
                                    }),
                                )
                            }
                        >
                            {activities.map((activity) => (
                                <option key={activity.id} value={activity.id}>
                                    {activity.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                )}
            </Panel>

            {sessions.length === 0 ? (
                <EmptyState
                    figure="siswa"
                    title="Belum ada sesi"
                    description="Sesi dibuat oleh admin sekolah."
                />
            ) : (
                <div className="grid items-start gap-4 min-[840px]:grid-cols-[minmax(0,2fr)_minmax(0,5fr)]">
                    <Panel title="Daftar sesi">
                        <nav
                            aria-label="Daftar sesi"
                            className="flex flex-col gap-2"
                        >
                            {sessions.map((item) => (
                                <Link
                                    key={item.id}
                                    href={link({ sesi: item.id })}
                                    preserveScroll
                                    aria-current={
                                        item.id === session?.id
                                            ? 'page'
                                            : undefined
                                    }
                                    className={cn(
                                        'flex items-start justify-between gap-2 rounded-md border px-3 py-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                        item.id === session?.id
                                            ? 'border-2 border-primary bg-accent'
                                            : 'border-border bg-background hover:border-primary',
                                    )}
                                >
                                    <span className="min-w-0">
                                        <span className="block text-label-lg">
                                            {longDate(item.date)}
                                        </span>
                                        <span className="block text-sm font-medium text-muted-foreground">
                                            {item.starts_at} – {item.ends_at}
                                            {item.state !== 'terjadwal' &&
                                                ` · ${item.present} hadir`}
                                        </span>
                                    </span>
                                    <SessionChip state={item.state} />
                                </Link>
                            ))}
                        </nav>
                    </Panel>

                    {session && (
                        <Panel
                            title="Kehadiran sesi"
                            action={<SessionChip state={session.state} />}
                        >
                            <p className="-mt-2 mb-3 text-sm font-medium text-muted-foreground">
                                {longDate(session.date)} · {session.starts_at} –{' '}
                                {session.ends_at}
                            </p>
                            {attendance.length === 0 ? (
                                <p className="text-sm font-medium text-muted-foreground">
                                    Kegiatan ini belum punya anggota.
                                </p>
                            ) : (
                                <>
                                    <ul className="flex flex-col gap-2 min-[600px]:hidden">
                                        {attendance.map((row) => (
                                            <li
                                                key={row.student_id}
                                                className="flex items-center gap-3 rounded-md border border-border p-3"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-label-lg">
                                                        {row.name}
                                                    </p>
                                                    <p className="text-sm font-medium text-muted-foreground">
                                                        {row.class ?? '-'}
                                                        {row.time &&
                                                            ` · ${row.time}`}
                                                    </p>
                                                    <div className="mt-1 flex flex-wrap gap-2">
                                                        <MethodChip
                                                            method={row.method}
                                                        />
                                                        <AttendanceChip
                                                            row={row}
                                                            state={
                                                                session.state
                                                            }
                                                        />
                                                    </div>
                                                </div>
                                                {session.state !==
                                                    'terjadwal' && (
                                                    <EditButton
                                                        label={`Koreksi ${row.name}`}
                                                        onClick={() =>
                                                            setCorrecting(row)
                                                        }
                                                    />
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                    <Table
                                        className="hidden shadow-none min-[600px]:block"
                                        head={
                                            <tr>
                                                <th className={TH}>Nama</th>
                                                <th className={TH}>Kelas</th>
                                                <th
                                                    className={cn(
                                                        TH,
                                                        'text-right',
                                                    )}
                                                >
                                                    Waktu
                                                </th>
                                                <th className={TH}>Status</th>
                                                <th
                                                    className={cn(
                                                        TH,
                                                        'text-right',
                                                    )}
                                                >
                                                    <span className="sr-only">
                                                        Koreksi
                                                    </span>
                                                </th>
                                            </tr>
                                        }
                                    >
                                        {attendance.map((row) => (
                                            <tr key={row.student_id}>
                                                <td
                                                    className={cn(
                                                        TD,
                                                        'text-base',
                                                    )}
                                                >
                                                    {row.name}
                                                </td>
                                                <td
                                                    className={cn(
                                                        TD,
                                                        'text-muted-foreground',
                                                    )}
                                                >
                                                    {row.class ?? '-'}
                                                </td>
                                                <td
                                                    className={cn(
                                                        TD,
                                                        'text-right tabular-nums',
                                                    )}
                                                >
                                                    <span className="inline-flex items-center justify-end gap-2">
                                                        {row.time ?? '-'}
                                                        <MethodChip
                                                            method={row.method}
                                                        />
                                                    </span>
                                                </td>
                                                <td className={TD}>
                                                    <AttendanceChip
                                                        row={row}
                                                        state={session.state}
                                                    />
                                                </td>
                                                <td
                                                    className={cn(
                                                        TD,
                                                        'py-1 text-right',
                                                    )}
                                                >
                                                    {session.state !==
                                                        'terjadwal' && (
                                                        <EditButton
                                                            label={`Koreksi ${row.name}`}
                                                            onClick={() =>
                                                                setCorrecting(
                                                                    row,
                                                                )
                                                            }
                                                        />
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </Table>
                                </>
                            )}
                        </Panel>
                    )}
                </div>
            )}

            <Dialog
                open={correcting !== null}
                onOpenChange={(open) => !open && setCorrecting(null)}
            >
                <DialogContent>
                    <DialogTitle>
                        Koreksi kehadiran {correcting?.name}
                    </DialogTitle>
                    <DialogDescription>
                        Koreksi dan alasannya tercatat di riwayat aktivitas.
                    </DialogDescription>
                    {correcting && session && (
                        <Correction
                            row={correcting}
                            sessionId={session.id}
                            onDone={() => setCorrecting(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </UserLayout>
    );
}

/** Belum ada catatan: "Belum absen" selama sesi dibuka, "Alpa" setelah selesai. */
function AttendanceChip({ row, state }: { row: Row; state: SessionState }) {
    if (row.status) {
        return <StatusChip status={row.status} />;
    }

    return state === 'selesai' ? (
        <StatusChip status="alpa" />
    ) : (
        <Chip tone="netral" icon="schedule" label="Belum absen" />
    );
}

function Correction({
    row,
    sessionId,
    onDone,
}: {
    row: Row;
    sessionId: number;
    onDone: () => void;
}) {
    const [status, setStatus] = useState<'hadir' | 'izin' | 'sakit' | 'alpa'>(
        row.status ?? 'hadir',
    );

    return (
        <Form
            {...correctActivity.form(sessionId)}
            transform={(data) => ({ ...data, student_id: row.student_id })}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="flex flex-col gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">
                            Status
                        </span>
                        <Segmented
                            name="status"
                            value={status}
                            onChange={setStatus}
                            columns={4}
                            options={[
                                ['hadir', 'Hadir'],
                                ['izin', 'Izin'],
                                ['sakit', 'Sakit'],
                                ['alpa', 'Alpa'],
                            ]}
                        />
                        <InputError
                            message={errors.status ?? errors.student_id}
                        />
                    </div>
                    <Field
                        id="reason"
                        label="Alasan koreksi"
                        error={errors.reason}
                    >
                        <Textarea
                            id="reason"
                            name="reason"
                            rows={3}
                            maxLength={500}
                            required
                            placeholder="Contoh: siswa hadir tetapi gagal absen karena sinyal"
                        />
                    </Field>
                    <Button disabled={processing}>
                        {processing && <Spinner />}
                        Simpan koreksi
                    </Button>
                </>
            )}
        </Form>
    );
}
