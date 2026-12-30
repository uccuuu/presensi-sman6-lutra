import { Link, router } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { LoadingImage } from '@/components/loading-image';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { EmptyState, MethodChip } from '@/components/user/ui';
import type { AttendanceMethod } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { homeroom } from '@/routes';
import { correction, selfies } from '@/routes/homeroom';
import type { PrayerType } from '@/types/app';

type Kind = 'masuk' | 'pulang' | PrayerType;
type Item = {
    id: number;
    user_id: number | null;
    name: string;
    time: string | null;
    distance: number | null;
    method: AttendanceMethod;
    photo: string | null;
};

const KINDS: [Kind, string][] = [
    ['masuk', 'Masuk'],
    ['pulang', 'Pulang'],
    ['dzuhur', 'Dzuhur'],
    ['jumat', 'Jumat'],
    ['ashar', 'Ashar'],
];

/**
 * Pemeriksaan swafoto siswa perwalian (PU-18, FR-PHOTO-04).
 * Foto dimuat lewat tautan bertanda tangan 10 menit; "Tandai bermasalah" membuka koreksi presensi siswa itu.
 */
export default function Selfies({
    date,
    type,
    items,
}: {
    date: string;
    type: Kind;
    items: Item[];
}) {
    const go = (query: { tanggal?: string; jenis?: Kind }) =>
        router.get(
            selfies.url({
                query: {
                    tanggal: query.tanggal ?? date,
                    jenis: query.jenis ?? type,
                },
            }),
            {},
            { preserveScroll: true, preserveState: true },
        );
    const today = new Date().toLocaleDateString('sv-SE');

    return (
        <UserLayout title="Pemeriksaan swafoto" back={homeroom.url()}>
            <div className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card md:flex-row md:items-end">
                <div className="grid gap-2 md:w-56">
                    <Label htmlFor="tanggal">Tanggal</Label>
                    <Input
                        id="tanggal"
                        type="date"
                        max={today}
                        value={date}
                        onChange={(e) =>
                            e.target.value && go({ tanggal: e.target.value })
                        }
                    />
                </div>
                <div className="grid flex-1 gap-2">
                    <span className="text-label-md">Jenis presensi</span>
                    <div
                        role="tablist"
                        aria-label="Jenis presensi"
                        className="flex flex-wrap gap-1"
                    >
                        {KINDS.map(([value, label]) => (
                            <button
                                key={value}
                                role="tab"
                                aria-selected={type === value}
                                onClick={() => go({ jenis: value })}
                                className={cn(
                                    'min-h-12 shrink-0 cursor-pointer rounded-md px-4 text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    type === value
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-background text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </div>
            </div>

            {items.length === 0 ? (
                <EmptyState
                    title="Belum ada yang absen"
                    description="Tidak ada presensi untuk pilihan ini."
                />
            ) : (
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                    {items.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-col overflow-hidden rounded-lg border border-border bg-card shadow-card"
                        >
                            <div className="aspect-[3/4] bg-accent">
                                {item.photo ? (
                                    <LoadingImage
                                        src={item.photo}
                                        alt={`Swafoto ${item.name}`}
                                        className="size-full object-cover"
                                    />
                                ) : (
                                    <div className="flex size-full flex-col items-center justify-center gap-1 p-2 text-center text-muted-foreground">
                                        <Icon
                                            name={
                                                item.method === 'qr'
                                                    ? 'qr_code_2'
                                                    : 'photo_camera'
                                            }
                                            className="text-4xl"
                                        />
                                        <span className="text-label-sm">
                                            {item.method === 'qr'
                                                ? 'Absen pakai kode QR'
                                                : 'Foto sudah dihapus'}
                                        </span>
                                    </div>
                                )}
                            </div>
                            <div className="flex flex-1 flex-col gap-1 p-3">
                                <p className="truncate text-label-md">
                                    {item.name}
                                </p>
                                <MethodChip method={item.method} />
                                <p className="text-sm font-medium text-muted-foreground tabular-nums">
                                    {item.time ?? 'Belum absen'}
                                    {item.distance !== null &&
                                        ` · ${item.distance} m dari batas`}
                                </p>
                                {item.user_id && (
                                    <Link
                                        href={correction.url({
                                            query: {
                                                siswa: item.user_id,
                                                tanggal: date,
                                                jenis:
                                                    type === 'masuk' ||
                                                    type === 'pulang'
                                                        ? 'harian'
                                                        : type,
                                            },
                                        })}
                                        className="mt-auto inline-flex min-h-12 items-center justify-center rounded-md text-label-md text-destructive hover:bg-status-pelanggaran focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        Tandai bermasalah
                                    </Link>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </UserLayout>
    );
}
