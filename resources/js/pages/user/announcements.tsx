import { Link } from '@inertiajs/react';
import { formatDistanceToNow, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { Icon } from '@/components/icon';
import { LoadingImage } from '@/components/loading-image';
import { Button } from '@/components/ui/button';
import { Chip, EmptyState, Sender } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { beranda } from '@/routes';
import { create } from '@/routes/announcements';

type Announcement = {
    id: number;
    title: string;
    body: string;
    image: string | null;
    sender: { name: string; role: string };
    target_type: 'semua' | 'jenjang' | 'kelas' | 'kegiatan';
    created_at: string;
    edited: boolean;
};

const TARGETS = {
    semua: 'Untuk semua',
    jenjang: 'Untuk jenjang Anda',
    kelas: 'Untuk kelas Anda',
    kegiatan: 'Untuk anggota kegiatan',
};

/** Pengumuman untuk pengguna (PU-13). */
export default function Announcements({
    announcements,
    canCreate,
}: {
    announcements: Announcement[];
    canCreate: boolean;
}) {
    const weekAgo = Date.now() - 7 * 24 * 3600 * 1000;

    return (
        <UserLayout title="Pengumuman" back={beranda.url()}>
            {canCreate && (
                <Button asChild className="min-[600px]:self-end">
                    <Link href={create.url()}>
                        <Icon name="add" />
                        Buat pengumuman
                    </Link>
                </Button>
            )}
            {announcements.length === 0 ? (
                <EmptyState
                    title="Belum ada pengumuman"
                    description="Pengumuman dari sekolah, guru, OSIS, dan pembina akan tampil di sini."
                />
            ) : (
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start">
                    {announcements.map((item) => (
                        <article
                            key={item.id}
                            className="flex gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                        >
                            <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-yellow-container text-navy">
                                <Icon name="campaign" />
                            </span>
                            <div className="min-w-0 flex-1">
                                <div className="flex items-start justify-between gap-2">
                                    <p className="text-label-sm text-muted-foreground">
                                        {TARGETS[item.target_type]} ·{' '}
                                        {formatDistanceToNow(
                                            parseISO(item.created_at),
                                            { addSuffix: true, locale: id },
                                        )}
                                        {item.edited && ' · diubah'}
                                    </p>
                                    {parseISO(item.created_at).getTime() >
                                        weekAgo && (
                                        <Chip tone="keterangan" label="Baru" />
                                    )}
                                </div>
                                <h2 className="text-label-lg">{item.title}</h2>
                                <p className="text-sm font-medium text-muted-foreground">
                                    <Sender sender={item.sender} />
                                </p>
                                <p className="mt-1 text-base break-words whitespace-pre-line">
                                    {item.body}
                                </p>
                                {item.image && (
                                    <a
                                        href={item.image}
                                        target="_blank"
                                        rel="noopener"
                                        className="mt-3 block w-fit rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <LoadingImage
                                            src={item.image}
                                            alt={`Gambar ${item.title}`}
                                            className="max-h-96 w-auto max-w-full rounded-md border border-border object-contain"
                                        />
                                        <span className="sr-only">
                                            (buka ukuran penuh)
                                        </span>
                                    </a>
                                )}
                            </div>
                        </article>
                    ))}
                </div>
            )}
        </UserLayout>
    );
}
