import { useState } from 'react';
import { EmptyState } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';

type Item = {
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
        <UserLayout title="Jadwal">
            <div
                role="tablist"
                aria-label="Hari"
                className="-mx-4 flex gap-1 overflow-x-auto px-4 md:mx-0 md:px-0"
            >
                {DAYS.map((name, i) => (
                    <button
                        key={name}
                        role="tab"
                        aria-selected={day === i + 1}
                        onClick={() => setDay(i + 1)}
                        className={cn(
                            'min-h-12 shrink-0 cursor-pointer rounded-md px-4 text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            day === i + 1
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-card text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {name}
                    </button>
                ))}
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
                            className="flex gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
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
                        </div>
                    ))
                )}
            </div>
        </UserLayout>
    );
}
