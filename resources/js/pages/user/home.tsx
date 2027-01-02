import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Button } from '@/components/ui/button';
import { StudentCard } from '@/components/user/student-card';
import { UserAvatar } from '@/components/user/user-avatar';
import {
    Chip,
    greeting,
    longDate,
    Panel,
    StatusChip,
} from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { guide, history } from '@/routes';
import { index as activities } from '@/routes/activities';
import {
    create as createAnnouncement,
    index as announcements,
} from '@/routes/announcements';
import { index as attendance } from '@/routes/attendance';
import { attendance as classAttendance } from '@/routes/classes';
import { index as journals } from '@/routes/journals';
import { index as leaveRequests } from '@/routes/leave-requests';
import { index as prayers } from '@/routes/prayers';
import type {
    IdentityCard as Card,
    PrayerToday,
    StudentCard as StudentCardData,
    Today,
} from '@/types/app';

type Lesson = {
    id: number | string;
    class_id: number;
    class: string;
    subject: string;
    period: number;
    starts_at: string | null;
    ends_at: string | null;
    journal: boolean;
    /** Kelas guru lain yang digantikan hari ini. */
    replacing: { id: number; name: string } | null;
};

type Props = {
    card: Card;
    studentCard: StudentCardData | null;
    teaching: Lesson[];
    isHomeroom: boolean;
    today: Today;
    prayers: PrayerToday[];
    announcement: { id: number; title: string } | null;
};

export default function Home({
    card,
    studentCard,
    teaching,
    isHomeroom,
    today,
    prayers: prayerList,
    announcement,
}: Props) {
    const isStudent = card.kind === 'siswa';
    const { user, prays, roles } = usePage().props.auth;
    const canAnnounce = roles.includes('guru') || roles.includes('osis');

    return (
        <UserLayout
            title="Beranda"
            header={
                <div className="flex min-w-0 items-center gap-3">
                    <UserAvatar
                        name={card.name}
                        src={user.avatar}
                        className="size-10 text-headline-sm"
                    />
                    {/* Dua baris setinggi avatar (40 px): tepi atas dan bawah teks sejajar dengan bulatan profil. */}
                    <div className="flex h-10 min-w-0 flex-col justify-between">
                        <h1 className="truncate text-headline-sm leading-[1.2]">
                            {isStudent ? 'Halo' : greeting(today.now)},{' '}
                            {card.name.split(' ')[0]}
                        </h1>
                        <p className="truncate text-sm leading-[1.2] font-medium text-muted-foreground">
                            {card.class ??
                                (card.kind === 'guru'
                                    ? 'Guru'
                                    : card.kind === 'pegawai'
                                      ? 'Tenaga Kependidikan'
                                      : 'Siswa')}
                        </p>
                    </div>
                </div>
            }
        >
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:items-start">
                <div className="flex min-w-0 flex-col gap-4">
                    {studentCard && <StudentCard card={studentCard} />}
                    <TodayCard today={today} />
                    {card.kind === 'guru' && <Teaching lessons={teaching} />}
                </div>

                <div className="flex min-w-0 flex-col gap-4">
                    {/* Di tablet dan laptop semua menu sudah ada di rel atau sidebar. */}
                    <Panel title="Menu" className="min-[600px]:hidden">
                        <div className="grid grid-cols-3 gap-2 min-[360px]:grid-cols-4">
                            {prays && (
                                <MenuLink
                                    href={prayers.url()}
                                    icon="mosque"
                                    label="Sholat"
                                />
                            )}
                            {isStudent && (
                                <MenuLink
                                    href={activities.url()}
                                    icon="groups"
                                    label="Kegiatan"
                                />
                            )}
                            {!isStudent && (
                                <MenuLink
                                    href={history.url()}
                                    icon="history"
                                    label="Riwayat"
                                />
                            )}
                            {/* Navigasi bawah wali kelas berisi Kelas, jadi Jurnal dibuka dari sini. */}
                            {isHomeroom && (
                                <MenuLink
                                    href={journals.url()}
                                    icon="menu_book"
                                    label="Jurnal"
                                />
                            )}
                            <MenuLink
                                href={leaveRequests.url()}
                                icon="description"
                                label="Pengajuan"
                            />
                            {canAnnounce && (
                                <MenuLink
                                    href={createAnnouncement.url()}
                                    icon="campaign"
                                    label="Buat pengumuman"
                                />
                            )}
                            <MenuLink
                                href={guide.url()}
                                icon="help"
                                label="Panduan"
                            />
                        </div>
                    </Panel>

                    {prayerList.length > 0 && (
                        <Panel
                            title="Sholat hari ini"
                            action={
                                <Link
                                    href={prayers.url()}
                                    className="-mr-2 inline-flex min-h-12 min-w-12 items-center justify-center text-label-md text-primary hover:underline"
                                >
                                    Buka
                                </Link>
                            }
                        >
                            <ul className="divide-y divide-border">
                                {prayerList.map((prayer) => (
                                    <li
                                        key={prayer.type}
                                        className="flex min-h-14 items-center gap-3 py-2"
                                    >
                                        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                                            <Icon name="mosque" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-label-lg">
                                                {prayer.label}
                                            </p>
                                            <p className="text-sm font-medium text-muted-foreground">
                                                {prayer.recorded_at ??
                                                    `${prayer.starts_at} – ${prayer.ends_at}`}
                                            </p>
                                        </div>
                                        {prayer.status ? (
                                            <StatusChip
                                                status={prayer.status}
                                            />
                                        ) : prayer.state === 'dibuka' ? (
                                            <Chip
                                                tone="keterangan"
                                                icon="schedule"
                                                label="Dibuka"
                                            />
                                        ) : prayer.state === 'lewat' ? (
                                            <Chip tone="netral" label="Lewat" />
                                        ) : (
                                            <Chip
                                                tone="netral"
                                                label="Belum dibuka"
                                            />
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}

                    <Link
                        href={announcements.url()}
                        className="flex min-h-16 items-center gap-3 rounded-lg border border-yellow bg-yellow-container p-4 shadow-card hover:brightness-[0.98] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-yellow text-navy">
                            <Icon name="campaign" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-label-lg">
                                {announcement?.title ?? 'Belum ada pengumuman'}
                            </p>
                            <p className="text-sm font-medium text-muted-foreground">
                                Lihat semua pengumuman
                            </p>
                        </div>
                        <Icon
                            name="chevron_right"
                            className="text-muted-foreground"
                        />
                    </Link>
                </div>
            </div>
        </UserLayout>
    );
}

function TodayCard({ today }: { today: Today }) {
    const done = today.masuk && today.pulang;

    return (
        <section className="flex flex-col gap-4 rounded-xl bg-primary p-4 text-white shadow-card">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="text-sm font-medium opacity-80">
                        Jadwal hari ini · {longDate(today.date)}
                    </p>
                    <p className="mt-1 text-headline-lg tabular-nums min-[440px]:text-display">
                        {today.schoolDay
                            ? `${today.schoolDay.check_in} – ${today.schoolDay.check_out}`
                            : 'Libur'}
                    </p>
                </div>
                {today.status && <StatusChip status={today.status} />}
            </div>
            {today.schoolDay && (
                <dl className="grid grid-cols-2 gap-2 text-sm">
                    <div className="rounded-md bg-white/10 px-3 py-2">
                        <dt className="font-medium">Masuk</dt>
                        <dd className="text-label-lg tabular-nums">
                            {today.masuk ?? 'Belum'}
                        </dd>
                    </div>
                    <div className="rounded-md bg-white/10 px-3 py-2">
                        <dt className="font-medium">Pulang</dt>
                        <dd className="text-label-lg tabular-nums">
                            {today.pulang ?? 'Belum'}
                        </dd>
                    </div>
                </dl>
            )}
            {today.schoolDay && !done && (
                <Button
                    asChild
                    className="w-full bg-yellow text-navy hover:bg-yellow/90"
                >
                    <Link href={attendance.url()}>
                        <Icon name="photo_camera" />
                        Absen sekarang
                    </Link>
                </Button>
            )}
        </section>
    );
}

function MenuLink({
    href,
    icon,
    label,
}: {
    href: string;
    icon: IconName;
    label: string;
}) {
    return (
        <Link
            href={href}
            // Tanpa kotak saat hover: umpan balik ada di kotak ikon (lebih pekat, mengecil saat ditekan) dan label berwarna primary.
            className="group flex min-h-20 flex-col items-center justify-start gap-2 rounded-md pt-1.5 text-center focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <span className="inline-flex size-10 items-center justify-center rounded-md bg-accent text-primary transition-[background-color,scale] duration-150 group-hover:bg-primary/15 group-active:scale-[0.98]">
                <Icon name={icon} />
            </span>
            <span className="text-label-sm transition-colors duration-150 group-hover:text-primary">
                {label}
            </span>
        </Link>
    );
}

/** Mengajar hari ini dengan pintasan kontrol kehadiran dan jurnal (PU-03 guru). */
function Teaching({ lessons }: { lessons: Lesson[] }) {
    return (
        <Panel title="Mengajar hari ini">
            {lessons.length === 0 ? (
                <p className="text-sm font-medium text-muted-foreground">
                    Tidak ada jadwal mengajar hari ini.
                </p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {lessons.map((lesson) => (
                        <li
                            key={lesson.id}
                            className="rounded-md border border-border p-3"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="text-label-lg">
                                        {lesson.class} · {lesson.subject}
                                    </p>
                                    <p className="text-sm font-medium text-muted-foreground tabular-nums">
                                        Jam ke-{lesson.period}
                                        {lesson.starts_at &&
                                            ` · ${lesson.starts_at}–${lesson.ends_at}`}
                                    </p>
                                    {lesson.replacing && (
                                        <p className="text-sm font-medium text-primary">
                                            Menggantikan {lesson.replacing.name}
                                        </p>
                                    )}
                                </div>
                                {lesson.journal && (
                                    <Chip
                                        tone="hadir"
                                        icon="check_circle"
                                        label="Jurnal terisi"
                                    />
                                )}
                            </div>
                            <div className="mt-3 grid grid-cols-1 gap-2 min-[380px]:grid-cols-2">
                                <Button asChild variant="outline" size="sm">
                                    <Link
                                        href={classAttendance.url(
                                            lesson.class_id,
                                            { query: { jam: lesson.period } },
                                        )}
                                    >
                                        Kontrol kehadiran
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    size="sm"
                                    variant={
                                        lesson.journal ? 'secondary' : 'default'
                                    }
                                >
                                    <Link
                                        href={journals.url({
                                            query: {
                                                kelas: lesson.class_id,
                                                jam: lesson.period,
                                                ganti: lesson.replacing?.id,
                                            },
                                        })}
                                    >
                                        {lesson.journal
                                            ? 'Ubah jurnal'
                                            : 'Isi jurnal'}
                                    </Link>
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}
