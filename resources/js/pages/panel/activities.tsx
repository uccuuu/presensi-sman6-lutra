import { Deferred, Form, Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import {
    ACTIVITY_TYPES,
    ConfirmDialog,
    DeleteButton,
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Segmented, Select } from '@/components/user/form';
import { Chip, EmptyState, longDate, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import {
    destroy,
    index,
    members as syncMembers,
    store,
    update,
} from '@/routes/panel/activities';
import {
    destroy as destroySession,
    store as storeSession,
} from '@/routes/panel/activities/sessions';

type Activity = {
    id: number;
    name: string;
    type: 'ekstrakurikuler' | 'kokurikuler';
    coach_id: number | null;
    coach: string | null;
    members_count: number;
};
type Session = {
    id: number;
    date: string;
    starts_at: string;
    ends_at: string;
    state: SessionState;
    present: number;
};
type Props = {
    activities: Activity[];
    selected: number | null;
    members: number[];
    sessions: Session[];
    students?: { id: number; name: string; class: string | null }[];
    coaches: { id: number; name: string }[];
};

/** Kelola kelas kegiatan, anggota, dan sesi (PA-14, FR-ACT-01 sampai FR-ACT-03). */
export default function Activities({
    activities,
    selected,
    members,
    sessions,
    students = [],
    coaches,
}: Props) {
    const [editing, setEditing] = useState<Activity | 'new' | null>(null);
    const [choosing, setChoosing] = useState(false);
    const [removing, setRemoving] = useState<'activity' | Session | null>(null);
    const [following, setFollowing] = useState(false);
    const [showAll, setShowAll] = useState(false);
    // Sesi terbaru dulu; dari yang mendatang cukup lima terdekat sampai diminta semua.
    const hidden = showAll
        ? 0
        : Math.max(
              0,
              sessions.filter((session) => session.state === 'terjadwal')
                  .length - 5,
          );
    const current =
        activities.find((activity) => activity.id === selected) ?? null;

    return (
        <UserLayout title="Kelas kegiatan" panel>
            {activities.length === 0 ? (
                <EmptyState
                    figure="siswa"
                    title="Belum ada kelas kegiatan"
                    description="Buat ekstrakurikuler atau kokurikuler pertama."
                >
                    <Button
                        type="button"
                        className="mt-2"
                        onClick={() => setEditing('new')}
                    >
                        <Icon name="add" />
                        Tambah kegiatan
                    </Button>
                </EmptyState>
            ) : (
                <div className="grid grid-cols-1 items-start gap-4 min-[840px]:grid-cols-[minmax(0,2fr)_minmax(0,5fr)]">
                    <Panel
                        title="Daftar kegiatan"
                        action={
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-12"
                                aria-label="Tambah kegiatan"
                                onClick={() => setEditing('new')}
                            >
                                <Icon name="add" />
                            </Button>
                        }
                    >
                        <nav
                            aria-label="Daftar kegiatan"
                            className="flex flex-col gap-2"
                        >
                            {activities.map((activity) => (
                                <Link
                                    key={activity.id}
                                    href={index.url({
                                        query: { kegiatan: activity.id },
                                    })}
                                    preserveScroll
                                    aria-current={
                                        activity.id === selected
                                            ? 'page'
                                            : undefined
                                    }
                                    className={cn(
                                        'rounded-md border px-3 py-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                        activity.id === selected
                                            ? 'border-2 border-primary bg-accent'
                                            : 'border-border bg-background hover:border-primary',
                                    )}
                                >
                                    <span className="block text-label-lg">
                                        {activity.name}
                                    </span>
                                    <span className="block text-sm font-medium text-primary">
                                        {ACTIVITY_TYPES[activity.type]} ·{' '}
                                        {activity.members_count} siswa
                                    </span>
                                </Link>
                            ))}
                        </nav>
                    </Panel>

                    {current && (
                        <Panel>
                            <div className="flex flex-col gap-3 border-b border-border pb-4 min-[600px]:flex-row min-[600px]:items-start min-[600px]:justify-between">
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="text-headline-sm">
                                            {current.name}
                                        </h2>
                                        <Chip
                                            tone="keterangan"
                                            label={ACTIVITY_TYPES[current.type]}
                                        />
                                    </div>
                                    <p className="text-sm font-medium text-muted-foreground">
                                        Pembina:{' '}
                                        {current.coach ?? 'belum ditentukan'} ·
                                        Anggota: {current.members_count} siswa
                                    </p>
                                </div>
                                <div className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] gap-2 min-[600px]:flex max-[379px]:[&>button]:gap-1 max-[379px]:[&>button]:px-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setChoosing(true)}
                                    >
                                        <Icon name="groups" />
                                        Anggota
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setEditing(current)}
                                    >
                                        <Icon name="edit" />
                                        Ubah
                                    </Button>
                                    <DeleteButton
                                        label={`Hapus ${current.name}`}
                                        onClick={() => setRemoving('activity')}
                                    />
                                </div>
                            </div>

                            <SessionForm key={current.id} activity={current} />

                            {sessions.length === 0 ? (
                                <p className="mt-4 text-sm font-medium text-muted-foreground">
                                    Belum ada sesi.
                                </p>
                            ) : (
                                <>
                                    {hidden > 0 && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="mt-4 w-full"
                                            onClick={() => setShowAll(true)}
                                        >
                                            Tampilkan {hidden} sesi mendatang
                                            lainnya
                                        </Button>
                                    )}
                                    <Table
                                        className="mt-4 shadow-none"
                                        head={
                                            <tr>
                                                <th className={TH}>Tanggal</th>
                                                <th className={TH}>Waktu</th>
                                                <th
                                                    className={cn(
                                                        TH,
                                                        'text-right',
                                                    )}
                                                >
                                                    Hadir
                                                </th>
                                                <th className={TH}>Status</th>
                                                <th className={TH}>
                                                    <span className="sr-only">
                                                        Aksi
                                                    </span>
                                                </th>
                                            </tr>
                                        }
                                    >
                                        {sessions
                                            .slice(hidden)
                                            .map((session) => (
                                                <tr key={session.id}>
                                                    <td
                                                        className={cn(
                                                            TD,
                                                            'min-w-40 text-base',
                                                        )}
                                                    >
                                                        {longDate(session.date)}
                                                    </td>
                                                    <td
                                                        className={cn(
                                                            TD,
                                                            'whitespace-nowrap tabular-nums',
                                                        )}
                                                    >
                                                        {session.starts_at.replace(
                                                            ':',
                                                            '.',
                                                        )}{' '}
                                                        –{' '}
                                                        {session.ends_at.replace(
                                                            ':',
                                                            '.',
                                                        )}
                                                    </td>
                                                    <td
                                                        className={cn(
                                                            TD,
                                                            'text-right tabular-nums',
                                                        )}
                                                    >
                                                        {session.present}
                                                    </td>
                                                    <td className={TD}>
                                                        <SessionChip
                                                            state={
                                                                session.state
                                                            }
                                                        />
                                                    </td>
                                                    <td
                                                        className={cn(
                                                            TD,
                                                            'py-1 text-right',
                                                        )}
                                                    >
                                                        {session.present ===
                                                            0 && (
                                                            <DeleteButton
                                                                label={`Hapus sesi ${longDate(session.date)}`}
                                                                onClick={() => {
                                                                    setFollowing(
                                                                        false,
                                                                    );
                                                                    setRemoving(
                                                                        session,
                                                                    );
                                                                }}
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
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
                    <DialogTitle>
                        {editing === 'new'
                            ? 'Tambah kelas kegiatan'
                            : 'Ubah kelas kegiatan'}
                    </DialogTitle>
                    <DialogDescription>
                        Pembina bisa guru, tenaga kependidikan, atau pelatih
                        dari luar sekolah. Perannya diberikan otomatis.
                    </DialogDescription>
                    {editing && (
                        <ActivityForm
                            activity={editing === 'new' ? null : editing}
                            coaches={coaches}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={removing !== null}
                title={
                    removing === 'activity'
                        ? `Hapus ${current?.name ?? ''}?`
                        : `Hapus sesi ${removing ? longDate(removing.date) : ''}?`
                }
                description={
                    removing === 'activity'
                        ? 'Anggota dan sesinya ikut terhapus. Kegiatan yang sudah punya catatan presensi tidak bisa dihapus.'
                        : 'Sesi yang sudah punya catatan presensi tidak bisa dihapus.'
                }
                confirm="Hapus"
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() =>
                    removing &&
                    current &&
                    router.delete(
                        removing === 'activity'
                            ? destroy.url(current.id)
                            : destroySession.url(removing.id),
                        {
                            data: { following },
                            preserveScroll: true,
                            onFinish: () => setRemoving(null),
                        },
                    )
                }
            >
                {removing !== null && removing !== 'activity' && (
                    <label className="flex min-h-12 cursor-pointer items-center gap-3 text-base">
                        <input
                            type="checkbox"
                            checked={following}
                            onChange={(event) =>
                                setFollowing(event.target.checked)
                            }
                            className="size-5 shrink-0 cursor-pointer accent-primary"
                        />
                        Hapus juga sesi mingguan sesudahnya (hari dan jam yang
                        sama)
                    </label>
                )}
            </ConfirmDialog>

            {current && (
                <MembersDialog
                    key={current.id}
                    open={choosing}
                    activity={current}
                    members={members}
                    students={students}
                    onClose={() => setChoosing(false)}
                />
            )}
        </UserLayout>
    );
}

function SessionForm({ activity }: { activity: Activity }) {
    const [date, setDate] = useState('');
    const [until, setUntil] = useState('');
    const count =
        date && until >= date
            ? Math.floor(
                  (Date.parse(until) - Date.parse(date)) / (7 * 86_400_000),
              ) + 1
            : 0;

    return (
        <Form
            {...storeSession.form(activity.id)}
            options={{ preserveScroll: true }}
            onSuccess={() => {
                setDate('');
                setUntil('');
            }}
            className="mt-4 rounded-md border border-border bg-background p-3"
        >
            {({ processing, errors }) => (
                <>
                    <h3 className="text-label-lg">Tambah sesi baru</h3>
                    {activity.type === 'kokurikuler' && (
                        <p className="text-sm font-medium text-muted-foreground">
                            Tanggal harus ditandai kokurikuler di kalender
                            akademik.
                        </p>
                    )}
                    <div className="mt-3 grid grid-cols-2 gap-3">
                        <div className="col-span-2 grid gap-1 min-[600px]:col-span-1">
                            <Label htmlFor="date">Tanggal sesi</Label>
                            <Input
                                id="date"
                                name="date"
                                type="date"
                                value={date}
                                onChange={(event) =>
                                    setDate(event.target.value)
                                }
                                required
                                className="h-12"
                                aria-invalid={errors.date ? true : undefined}
                            />
                        </div>
                        <div className="col-span-2 grid gap-1 min-[600px]:col-span-1">
                            <Label htmlFor="repeat_until">
                                Ulangi tiap minggu sampai (opsional)
                            </Label>
                            <Input
                                id="repeat_until"
                                name="repeat_until"
                                type="date"
                                value={until}
                                min={date || undefined}
                                onChange={(event) =>
                                    setUntil(event.target.value)
                                }
                                className="h-12"
                                aria-describedby="repeat-hint"
                                aria-invalid={
                                    errors.repeat_until ? true : undefined
                                }
                            />
                        </div>
                        <p
                            id="repeat-hint"
                            className="col-span-2 text-sm font-medium text-muted-foreground"
                        >
                            {count > 1
                                ? `${count} sesi, tiap hari ${longDate(date).split(',')[0]}. Tanggal ${activity.type === 'kokurikuler' ? 'yang tidak ditandai kokurikuler' : 'libur'} dilewati.`
                                : 'Kosongkan pengulangan untuk membuat satu sesi saja.'}
                        </p>
                        <div className="grid gap-1">
                            <Label htmlFor="starts_at">Mulai</Label>
                            <Input
                                id="starts_at"
                                name="starts_at"
                                type="time"
                                defaultValue="13:30"
                                required
                                className="h-12"
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="ends_at">Selesai</Label>
                            <Input
                                id="ends_at"
                                name="ends_at"
                                type="time"
                                defaultValue="15:00"
                                required
                                className="h-12"
                            />
                        </div>
                        <Button disabled={processing} className="col-span-2">
                            {processing ? <Spinner /> : <Icon name="add" />}
                            {count > 1 ? `Tambah ${count} sesi` : 'Tambah sesi'}
                        </Button>
                    </div>
                    <InputError
                        message={
                            errors.date ??
                            errors.repeat_until ??
                            errors.starts_at ??
                            errors.ends_at
                        }
                        className="mt-2"
                    />
                </>
            )}
        </Form>
    );
}

function ActivityForm({
    activity,
    coaches,
    onDone,
}: {
    activity: Activity | null;
    coaches: Props['coaches'];
    onDone: () => void;
}) {
    const [type, setType] = useState<Activity['type']>(
        activity?.type ?? 'ekstrakurikuler',
    );

    return (
        <Form
            {...(activity ? update.form(activity.id) : store.form())}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="flex flex-col gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <Field id="name" label="Nama kegiatan" error={errors.name}>
                        <Input
                            id="name"
                            name="name"
                            defaultValue={activity?.name}
                            placeholder="Pramuka"
                            maxLength={100}
                            required
                        />
                    </Field>
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">
                            Jenis
                        </span>
                        <Segmented
                            name="type"
                            value={type}
                            onChange={setType}
                            columns={2}
                            options={[
                                ['ekstrakurikuler', 'Ekstrakurikuler'],
                                ['kokurikuler', 'Kokurikuler'],
                            ]}
                        />
                    </div>
                    <Field
                        id="coach_id"
                        label="Pembina"
                        error={errors.coach_id}
                    >
                        <Select
                            id="coach_id"
                            name="coach_id"
                            defaultValue={activity?.coach_id ?? ''}
                        >
                            <option value="">Belum ditentukan</option>
                            {coaches.map((coach) => (
                                <option key={coach.id} value={coach.id}>
                                    {coach.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Button disabled={processing}>
                        {processing && <Spinner />}
                        Simpan
                    </Button>
                </>
            )}
        </Form>
    );
}

function MembersDialog({
    open,
    activity,
    members,
    students,
    onClose,
}: {
    open: boolean;
    activity: Activity;
    members: number[];
    students: NonNullable<Props['students']>;
    onClose: () => void;
}) {
    const [chosen, setChosen] = useState(() => new Set(members));
    const [query, setQuery] = useState('');
    const [saving, setSaving] = useState(false);
    const shown = useMemo(
        () =>
            students.filter((student) =>
                `${student.name} ${student.class ?? ''}`
                    .toLowerCase()
                    .includes(query.toLowerCase()),
            ),
        [students, query],
    );

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!value) {
                    setChosen(new Set(members));
                    onClose();
                }
            }}
        >
            <DialogContent
                size="lg"
                className="grid-rows-[auto_auto_auto_minmax(0,1fr)_auto] overflow-hidden"
            >
                <DialogTitle>Anggota {activity.name}</DialogTitle>
                <DialogDescription>
                    {chosen.size} siswa dipilih
                </DialogDescription>
                <Input
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder="Cari nama atau kelas"
                    aria-label="Cari siswa"
                />
                <Deferred
                    data="students"
                    fallback={<Spinner className="mx-auto my-10 size-8" />}
                >
                    <ul className="min-h-0 overflow-y-auto rounded-md border border-border">
                        {shown.map((student) => (
                            <li
                                key={student.id}
                                className="border-b border-border last:border-0"
                            >
                                <label className="flex min-h-12 cursor-pointer items-center gap-3 px-3 hover:bg-accent">
                                    <input
                                        type="checkbox"
                                        checked={chosen.has(student.id)}
                                        onChange={(event) => {
                                            const next = new Set(chosen);
                                            if (event.target.checked) {
                                                next.add(student.id);
                                            } else {
                                                next.delete(student.id);
                                            }
                                            setChosen(next);
                                        }}
                                        className="size-5 cursor-pointer accent-primary"
                                    />
                                    <span className="min-w-0 flex-1 truncate text-base">
                                        {student.name}
                                    </span>
                                    <span className="text-sm font-medium text-muted-foreground">
                                        {student.class ?? '-'}
                                    </span>
                                </label>
                            </li>
                        ))}
                    </ul>
                </Deferred>
                <Button
                    type="button"
                    disabled={saving}
                    onClick={() =>
                        router.put(
                            syncMembers.url(activity.id),
                            { student_ids: [...chosen] },
                            {
                                preserveScroll: true,
                                onStart: () => setSaving(true),
                                onFinish: () => setSaving(false),
                                onSuccess: onClose,
                            },
                        )
                    }
                >
                    {saving && <Spinner />}
                    Simpan anggota
                </Button>
            </DialogContent>
        </Dialog>
    );
}
