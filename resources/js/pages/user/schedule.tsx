import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { attendance as classAttendance } from '@/routes/classes';
import { index as journals } from '@/routes/journals';

type Item = {
    class_id: number;
    id: number;
    day: number;
    period: number;
    starts_at: string;
    ends_at: string;
    subject: string;
    teacher: string;
    class: string;
};

const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

/** Jadwal pelajaran per hari (PU-10). Guru melihat jadwal mengajarnya. */
export default function Schedule({
    schedules,
    today,
    forTeacher,
}: {
    schedules: Item[];
    today: number;
    forTeacher: boolean;
}) {
    const [day, setDay] = useState(today >= 1 && today <= 6 ? today : 1);
    const items = schedules.filter((item) => item.day === day);

    return (
        <UserLayout title={forTeacher ? 'Jadwal mengajar' : 'Jadwal'}>
            {/* HP: geser ke samping; batang gulir disembunyikan, dan sisa yang mungkin
                tampil (WebKit lama) terdorong ke bawah lalu terpotong pembungkus.
                Tablet/laptop: tombol hari mengisi lebar penuh, sejajar kartu di bawahnya. */}
            <div className="-mx-4 overflow-hidden min-[600px]:mx-0">
                <div
                    role="tablist"
                    aria-label="Hari"
                    className="-mb-5 flex [scrollbar-width:none] gap-1 overflow-x-auto px-4 pb-5 min-[600px]:px-0 [&::-webkit-scrollbar]:hidden"
                >
                    {DAYS.map((name, i) => (
                        <button
                            key={name}
                            role="tab"
                            aria-selected={day === i + 1}
                            onClick={() => setDay(i + 1)}
                            className={cn(
                                'min-h-12 shrink-0 cursor-pointer rounded-md px-4 text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset min-[600px]:flex-1',
                                day === i + 1
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-card text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {name}
                        </button>
                    ))}
                </div>
            </div>

            <div
                role="tabpanel"
                className="grid grid-cols-1 gap-2 lg:grid-cols-2"
            >
                {items.length === 0 ? (
                    <EmptyState
                        title="Tidak ada jadwal"
                        description={`Belum ada jadwal pelajaran untuk hari ${DAYS[day - 1]}.`}
                    />
                ) : (
                    items.map((item) => (
                        <div
                            key={item.id}
                            className="flex flex-wrap gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                        >
                            <div className="flex w-16 shrink-0 flex-col">
                                <span className="text-label-sm text-muted-foreground">
                                    Jam ke-{item.period}
                                </span>
                                <span className="text-label-md tabular-nums">
                                    {item.starts_at}
                                </span>
                                <span className="text-sm font-medium text-muted-foreground tabular-nums">
                                    {item.ends_at}
                                </span>
                            </div>
                            <div className="min-w-0">
                                <p className="text-label-lg">{item.subject}</p>
                                <p className="text-sm font-medium text-muted-foreground">
                                    {forTeacher
                                        ? `Kelas ${item.class}`
                                        : item.teacher}
                                </p>
                            </div>
                            {forTeacher && (
                                <div className="grid w-full grid-cols-1 gap-2 min-[380px]:grid-cols-2">
                                    {day === today ? (
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link
                                                href={classAttendance.url(
                                                    item.class_id,
                                                    {
                                                        query: {
                                                            jam: item.period,
                                                        },
                                                    },
                                                )}
                                            >
                                                Kontrol kehadiran
                                            </Link>
                                        </Button>
                                    ) : (
                                        <span className="flex items-center text-sm font-medium text-muted-foreground">
                                            Kontrol kehadiran di hari ini
                                        </span>
                                    )}
                                    <Button asChild size="sm">
                                        <Link
                                            href={journals.url({
                                                query: {
                                                    kelas: item.class_id,
                                                    jam: item.period,
                                                },
                                            })}
                                        >
                                            Isi jurnal
                                        </Link>
                                    </Button>
                                </div>
                            )}
                        </div>
                    ))
                )}
            </div>
        </UserLayout>
    );
}
