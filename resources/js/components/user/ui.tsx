import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import type { ReactNode } from 'react';
import { usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import {
    StudentFigure,
    StudentsIllustration,
    TeacherFigure,
    TeachersIllustration,
} from '@/components/school-illustration';
import { cn } from '@/lib/utils';

export function Panel({
    title,
    action,
    className,
    children,
}: {
    title?: string;
    action?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            className={cn(
                'rounded-lg border border-border bg-card p-4 shadow-card',
                className,
            )}
        >
            {(title || action) && (
                <div className="mb-3 flex items-center justify-between gap-2">
                    {title && <h2 className="text-headline-sm">{title}</h2>}
                    {action}
                </div>
            )}
            {children}
        </section>
    );
}

type Tone = 'hadir' | 'perhatian' | 'pelanggaran' | 'keterangan' | 'netral';

const TONES: Record<Tone, string> = {
    hadir: 'bg-status-hadir text-on-status-hadir',
    perhatian: 'bg-status-perhatian text-on-status-perhatian',
    pelanggaran: 'bg-status-pelanggaran text-on-status-pelanggaran',
    keterangan: 'bg-status-keterangan text-on-status-keterangan',
    netral: 'bg-border text-muted-foreground',
};

const STATUSES: Record<string, [string, Tone, IconName]> = {
    hadir: ['Hadir', 'hadir', 'check_circle'],
    terlambat: ['Terlambat', 'perhatian', 'schedule'],
    cepat_pulang: ['Cepat pulang', 'perhatian', 'logout'],
    izin: ['Izin', 'keterangan', 'description'],
    sakit: ['Sakit', 'keterangan', 'description'],
    dinas_luar: ['Dinas luar', 'keterangan', 'badge'],
    alpa: ['Alpa', 'pelanggaran', 'cancel'],
    menunggu: ['Menunggu', 'perhatian', 'schedule'],
    disetujui: ['Disetujui', 'hadir', 'check_circle'],
    ditolak: ['Ditolak', 'pelanggaran', 'cancel'],
    berhalangan: ['Berhalangan', 'keterangan', 'do_not_disturb_on'],
    tidak_sholat: ['Tidak sholat', 'pelanggaran', 'cancel'],
};

/** Chip status: selalu ikon dan teks, tidak hanya warna (DESIGN.md bagian 2). */
export function StatusChip({ status }: { status: string }) {
    const [label, tone, icon] = STATUSES[status] ?? [status, 'netral', 'help'];

    return <Chip tone={tone} icon={icon} label={label} />;
}

export function Chip({
    tone,
    icon,
    label,
}: {
    tone: Tone;
    icon?: IconName;
    label: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center gap-1 rounded-sm px-2 py-1 text-label-sm',
                TONES[tone],
            )}
        >
            {icon && <Icon name={icon} className="text-base" />}
            {label}
        </span>
    );
}

export type AttendanceMethod = 'foto' | 'qr' | null;

/** Cara absen tercatat: swafoto atau kode QR sekolah. Kosong untuk catatan dari koreksi atau pengajuan. */
export function MethodChip({ method }: { method: AttendanceMethod }) {
    if (!method) {
        return null;
    }

    return method === 'qr' ? (
        <Chip tone="netral" icon="qr_code_2" label="QR" />
    ) : (
        <Chip tone="netral" icon="photo_camera" label="Foto" />
    );
}

/** Penanda pengurus OSIS di samping nama siswa; bukan status, jadi memakai biru tua polos tanpa ikon. */
export function OsisBadge() {
    return (
        <span className="inline-flex shrink-0 items-center rounded-sm bg-navy px-2 py-0.5 text-label-sm text-white">
            OSIS
        </span>
    );
}

/** Nama pengirim pengumuman dan sebutannya, mis. "Rina Sari, S.Pd. · Guru". */
export function Sender({ sender }: { sender: { name: string; role: string } }) {
    return (
        <span className="inline-flex max-w-full flex-wrap items-center gap-x-1.5 gap-y-1">
            <span className="min-w-0 break-words">{sender.name}</span>
            {sender.role === 'OSIS' ? <OsisBadge /> : `· ${sender.role}`}
        </span>
    );
}

export function EmptyState({
    title,
    description,
    children,
    figure,
}: {
    title: string;
    description?: string;
    children?: ReactNode;
    figure?: 'siswa' | 'guru';
}) {
    return (
        // col-span-full: di dalam grid dua kolom tetap selebar penuh, jadi karakter di tengah.
        <div className="col-span-full flex flex-col items-center gap-2 rounded-lg border border-border bg-card px-4 py-6 text-center shadow-card">
            <Character className="h-28 w-auto" figure={figure} />
            <p className="text-headline-sm">{title}</p>
            {description && (
                <p className="text-sm font-medium text-muted-foreground">
                    {description}
                </p>
            )}
            {children}
        </div>
    );
}

export const LEAVE_LABELS = {
    izin: 'Izin',
    sakit: 'Sakit',
    cepat_pulang: 'Cepat pulang',
    dinas_luar: 'Dinas luar',
};

/** Hari pelajaran; indeks 0 = Senin (ISO 1). */
export const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

/** "Senin, 14 Desember 2026" */
export function longDate(date: string): string {
    return format(parseISO(date), 'EEEE, d MMMM yyyy', { locale: id });
}

/** "Sen, 14 Des" */
export function shortDate(date: string): string {
    return format(parseISO(date), 'EEE, d MMM', { locale: id });
}

export function dateRange(start: string, end: string): string {
    return start === end
        ? longDate(start)
        : `${format(parseISO(start), start.slice(0, 4) === end.slice(0, 4) ? 'd MMM' : 'd MMM yyyy', { locale: id })} – ${format(parseISO(end), 'd MMM yyyy', { locale: id })}`;
}

/**
 * Ilustrasi tokoh (FR-UI-01). Bawaan: tokoh siswa untuk akun siswa, tokoh guru untuk akun lain.
 * Halaman panel yang membahas siswa memaksa tokoh siswa lewat figure="siswa".
 * Dua tokoh bila jenis kelamin tidak tercatat.
 */
export function Character({
    className,
    figure,
}: {
    className?: string;
    figure?: 'siswa' | 'guru';
}) {
    const { gender, roles } = usePage().props.auth;
    const student =
        (figure ?? (roles.includes('siswa') ? 'siswa' : 'guru')) === 'siswa';

    if (!gender || (student && !roles.includes('siswa'))) {
        // Akun guru di halaman tentang siswa: tampilkan sepasang siswa, bukan wajah pengguna.
        return student ? (
            <StudentsIllustration className={className} />
        ) : (
            <TeachersIllustration className={className} />
        );
    }

    return student ? (
        <StudentFigure gender={gender} className={className} />
    ) : (
        <TeacherFigure gender={gender} className={className} />
    );
}

/** Salam sesuai jam server WITA ("07:15"). */
export function greeting(now: string): string {
    const hour = Number(now.slice(0, 2));

    return hour < 11
        ? 'Selamat pagi'
        : hour < 15
          ? 'Selamat siang'
          : hour < 18
            ? 'Selamat sore'
            : 'Selamat malam';
}
