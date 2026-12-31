import { router, usePoll } from '@inertiajs/react';
import { lazy, Suspense, useState } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Chip, EmptyState, StatusChip } from '@/components/user/ui';
import { Spinner } from '@/components/ui/spinner';
import UserLayout from '@/layouts/user-layout';
import { beranda } from '@/routes';
import { store } from '@/routes/prayer-attendance';
import type { Area, PrayerToday } from '@/types/app';

// Peta dan kamera baru diunduh saat tombol absen ditekan.
const OnSiteCapture = lazy(() => import('@/components/user/on-site-capture'));

type Props = {
    prayers: PrayerToday[];
    gender: 'L' | 'P';
    isSchoolDay: boolean;
    area: Area | null;
};

/** Presensi sholat hari ini (PU-05). Berhalangan hanya untuk siswi dan tanpa swafoto. */
export default function Prayers({ prayers, gender, isSchoolDay, area }: Props) {
    const [capturing, setCapturing] = useState<PrayerToday | null>(null);
    const [excused, setExcused] = useState<PrayerToday | null>(null);
    const [busy, setBusy] = useState(false);
    // Rentang waktu dibuka dan ditutup oleh jam server.
    usePoll(60_000, { only: ['prayers'], onNetworkError: () => false });

    if (capturing) {
        return (
            <UserLayout title={`Sholat ${capturing.label}`} width="narrow">
                <Suspense
                    fallback={<Spinner className="mx-auto my-16 size-8" />}
                >
                    <OnSiteCapture
                        title={`Absen sholat ${capturing.label}`}
                        area={area}
                        url={store.url()}
                        data={{ type: capturing.type, status: 'hadir' }}
                        onCancel={() => setCapturing(null)}
                        onDone={() => setCapturing(null)}
                    />
                </Suspense>
            </UserLayout>
        );
    }

    return (
        <UserLayout title="Sholat hari ini" back={beranda.url()}>
            {!isSchoolDay || prayers.length === 0 ? (
                <EmptyState
                    title={
                        isSchoolDay
                            ? 'Waktu sholat belum diatur'
                            : 'Hari ini libur'
                    }
                    description={
                        isSchoolDay
                            ? 'Admin sekolah belum mengatur rentang waktu sholat.'
                            : 'Presensi sholat hanya pada hari sekolah.'
                    }
                />
            ) : (
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start xl:grid-cols-3">
                    {prayers.map((prayer) => (
                        <section
                            key={prayer.type}
                            className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                        >
                            <div className="flex items-center gap-3">
                                <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                                    <Icon name="mosque" />
                                </span>
                                <div className="min-w-0 flex-1">
                                    <h2 className="text-label-lg">
                                        {prayer.label}
                                    </h2>
                                    <p className="text-sm font-medium text-muted-foreground">
                                        {prayer.recorded_at
                                            ? `Tercatat ${prayer.recorded_at}`
                                            : `Dibuka ${prayer.starts_at} sampai ${prayer.ends_at}`}
                                    </p>
                                </div>
                                {prayer.status ? (
                                    <StatusChip status={prayer.status} />
                                ) : prayer.state === 'dibuka' ? (
                                    <Chip
                                        tone="keterangan"
                                        icon="schedule"
                                        label="Dibuka"
                                    />
                                ) : (
                                    <Chip
                                        tone="netral"
                                        label={
                                            prayer.state === 'lewat'
                                                ? 'Lewat'
                                                : 'Belum dibuka'
                                        }
                                    />
                                )}
                            </div>
                            {!prayer.status && prayer.state === 'dibuka' && (
                                <div className="flex flex-col gap-2">
                                    <Button
                                        className="w-full"
                                        onClick={() => setCapturing(prayer)}
                                    >
                                        <Icon name="photo_camera" />
                                        Absen {prayer.label}
                                    </Button>
                                    {gender === 'P' && (
                                        <Button
                                            variant="outline"
                                            className="w-full"
                                            onClick={() => setExcused(prayer)}
                                        >
                                            <Icon name="do_not_disturb_on" />
                                            Saya berhalangan
                                        </Button>
                                    )}
                                </div>
                            )}
                        </section>
                    ))}
                </div>
            )}

            <Dialog
                open={excused !== null}
                onOpenChange={(open) => !open && setExcused(null)}
            >
                <DialogContent>
                    <DialogTitle>
                        Berhalangan sholat {excused?.label}?
                    </DialogTitle>
                    <DialogDescription>
                        Catatan ini terkirim ke wali kelas dan tidak bisa diubah
                        sendiri.
                    </DialogDescription>
                    <Button
                        className="w-full"
                        disabled={busy}
                        onClick={() =>
                            excused &&
                            router.post(
                                store.url(),
                                { type: excused.type, status: 'berhalangan' },
                                {
                                    preserveScroll: true,
                                    onStart: () => setBusy(true),
                                    onError: (errors) =>
                                        toast.error(errors.attendance),
                                    onFinish: () => {
                                        setBusy(false);
                                        setExcused(null);
                                    },
                                },
                            )
                        }
                    >
                        Ya, saya berhalangan
                    </Button>
                    <DialogClose asChild>
                        <Button variant="ghost" className="w-full">
                            Batal
                        </Button>
                    </DialogClose>
                </DialogContent>
            </Dialog>
        </UserLayout>
    );
}
