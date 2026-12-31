import { usePoll } from '@inertiajs/react';
import { lazy, Suspense, useState } from 'react';
import { Icon } from '@/components/icon';
import { Button } from '@/components/ui/button';
import { Chip, EmptyState, shortDate, StatusChip } from '@/components/user/ui';
import { Spinner } from '@/components/ui/spinner';
import UserLayout from '@/layouts/user-layout';
import { todayWita } from '@/lib/date';
import { beranda } from '@/routes';
import { store } from '@/routes/activity-attendance';
import type { Area, SessionInfo } from '@/types/app';

type Activity = {
    id: number;
    name: string;
    type: 'ekstrakurikuler' | 'kokurikuler';
    session: SessionInfo | null;
};

// Peta dan kamera baru diunduh saat tombol absen ditekan.
const OnSiteCapture = lazy(() => import('@/components/user/on-site-capture'));

/** Kelas kegiatan yang diikuti siswa dan presensi sesinya (PU-06). */
export default function Activities({
    activities,
    area,
}: {
    activities: Activity[];
    area: Area | null;
}) {
    const [capturing, setCapturing] = useState<SessionInfo | null>(null);
    const today = todayWita();
    // Sesi dibuka dan ditutup oleh jam server.
    usePoll(60_000, { only: ['activities'], onNetworkError: () => false });

    if (capturing) {
        return (
            <UserLayout title={capturing.activity} width="narrow">
                <Suspense
                    fallback={<Spinner className="mx-auto my-16 size-8" />}
                >
                    <OnSiteCapture
                        title={`Absen ${capturing.activity}`}
                        area={area}
                        url={store.url(capturing.id)}
                        onCancel={() => setCapturing(null)}
                        onDone={() => setCapturing(null)}
                    />
                </Suspense>
            </UserLayout>
        );
    }

    return (
        <UserLayout title="Kelas kegiatan" back={beranda.url()}>
            {activities.length === 0 ? (
                <EmptyState
                    title="Belum terdaftar di kegiatan"
                    description="Hubungi pembina atau admin sekolah untuk mendaftar ekstrakurikuler."
                />
            ) : (
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start">
                    {activities.map((activity) => {
                        const session = activity.session;
                        const open =
                            session &&
                            session.state === 'dibuka' &&
                            !session.status;

                        return (
                            <section
                                key={activity.id}
                                className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                            >
                                <div className="flex items-start gap-3">
                                    <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                                        <Icon
                                            name={
                                                activity.type === 'kokurikuler'
                                                    ? 'event'
                                                    : 'groups'
                                            }
                                        />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="text-label-sm text-muted-foreground capitalize">
                                            {activity.type}
                                        </p>
                                        <h2 className="text-label-lg">
                                            {activity.name}
                                        </h2>
                                        <p className="text-sm font-medium text-muted-foreground">
                                            {session
                                                ? `${session.date === today ? 'Hari ini' : shortDate(session.date)}, ${session.starts_at} sampai ${session.ends_at}`
                                                : 'Belum ada sesi terjadwal'}
                                        </p>
                                    </div>
                                    {session?.status ? (
                                        <StatusChip status={session.status} />
                                    ) : session?.state === 'dibuka' ? (
                                        <Chip
                                            tone="hadir"
                                            icon="schedule"
                                            label="Sesi dibuka"
                                        />
                                    ) : null}
                                </div>
                                {open && (
                                    <Button
                                        className="w-full"
                                        onClick={() => setCapturing(session)}
                                    >
                                        <Icon name="photo_camera" />
                                        Absen kegiatan
                                    </Button>
                                )}
                            </section>
                        );
                    })}
                </div>
            )}
        </UserLayout>
    );
}
