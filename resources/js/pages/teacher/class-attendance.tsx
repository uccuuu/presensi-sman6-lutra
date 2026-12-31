import { useState } from 'react';
import { Icon } from '@/components/icon';
import { UserAvatar } from '@/components/user/user-avatar';
import { Input } from '@/components/ui/input';
import { DailyCorrectionDialog } from '@/components/user/daily-correction-dialog';
import { Chip, EmptyState, MethodChip, StatusChip } from '@/components/user/ui';
import type { AttendanceMethod } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { beranda } from '@/routes';

type Row = {
    user_id: number;
    name: string;
    avatar: string | null;
    status: string | null;
    late_minutes: number | null;
    masuk: string | null;
    method: AttendanceMethod;
};

type Props = {
    class: { id: number; name: string };
    period: number | null;
    date: string;
    students: Row[];
};

const KETERANGAN = ['izin', 'sakit', 'dinas_luar'];

/** Kontrol kehadiran siswa di kelas yang sedang diajar (PU-12). */
export default function ClassAttendance({
    class: schoolClass,
    period,
    date,
    students,
}: Props) {
    const [query, setQuery] = useState('');
    const [editing, setEditing] = useState<Row | null>(null);
    const count = (match: (s: string | null) => boolean) =>
        students.filter((s) => match(s.status)).length;
    const shown = students.filter((s) =>
        s.name.toLowerCase().includes(query.trim().toLowerCase()),
    );

    return (
        <UserLayout
            title={`Kelas ${schoolClass.name}${period ? ` · Jam ke-${period}` : ''}`}
            back={beranda.url()}
        >
            <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                {(
                    [
                        [
                            'Hadir',
                            count((s) => s === 'hadir' || s === 'cepat_pulang'),
                            'text-on-status-hadir',
                        ],
                        [
                            'Terlambat',
                            count((s) => s === 'terlambat'),
                            'text-on-status-perhatian',
                        ],
                        [
                            'Keterangan',
                            count((s) => s !== null && KETERANGAN.includes(s)),
                            'text-on-status-keterangan',
                        ],
                        [
                            'Alpa',
                            count((s) => s === 'alpa'),
                            'text-on-status-pelanggaran',
                        ],
                    ] as const
                ).map(([label, value, color]) => (
                    <div
                        key={label}
                        className="flex flex-col-reverse rounded-lg border border-border bg-card p-3 text-center shadow-card"
                    >
                        <dt className="text-sm font-medium text-muted-foreground">
                            {label}
                        </dt>
                        <dd
                            className={`text-headline-lg tabular-nums ${color}`}
                        >
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>

            <div className="relative">
                <Icon
                    name="search"
                    className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder="Cari nama siswa"
                    aria-label="Cari nama siswa"
                    className="pl-12"
                />
            </div>

            {students.length === 0 ? (
                <EmptyState title="Belum ada siswa di kelas ini" />
            ) : (
                <ul className="grid grid-cols-1 gap-2 lg:grid-cols-2">
                    {shown.map((student) => (
                        <li
                            key={student.user_id}
                            className="flex items-center gap-3 rounded-lg border border-border bg-card p-3 shadow-card"
                        >
                            <UserAvatar
                                name={student.name}
                                src={student.avatar}
                                className="size-11 text-label-lg"
                            />
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-label-lg">
                                    {student.name}
                                </p>
                                <div className="mt-1 flex flex-wrap items-center gap-2 text-sm font-medium text-muted-foreground">
                                    {student.status ? (
                                        <StatusChip status={student.status} />
                                    ) : (
                                        <Chip
                                            tone="netral"
                                            label="Belum absen"
                                        />
                                    )}
                                    {student.masuk && (
                                        <span className="tabular-nums">
                                            Masuk {student.masuk}
                                        </span>
                                    )}
                                    <MethodChip method={student.method} />
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setEditing(student)}
                                aria-label={`Ubah status ${student.name}`}
                                className="inline-flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-md text-primary hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <Icon name="edit" />
                            </button>
                        </li>
                    ))}
                    {shown.length === 0 && (
                        <li className="text-sm font-medium text-muted-foreground">
                            Tidak ada nama yang cocok.
                        </li>
                    )}
                </ul>
            )}

            <DailyCorrectionDialog
                student={editing}
                date={date}
                onClose={() => setEditing(null)}
            />
        </UserLayout>
    );
}
