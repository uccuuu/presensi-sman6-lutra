import { formatDistanceToNow, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { Icon } from '@/components/icon';
import { Chip, EmptyState } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { beranda } from '@/routes';

type Announcement = {
    id: number;
    title: string;
    body: string;
    image: string | null;
    target_type: 'semua' | 'jenjang' | 'kelas' | 'kegiatan';
    created_at: string;
};

const SOURCES = {
    semua: 'Sekolah',
    jenjang: 'Jenjang',
    kelas: 'Wali kelas',
    kegiatan: 'Kegiatan',
};

/** Pengumuman untuk pengguna (PU-13). */
export default function Announcements({
    announcements,
}: {
    announcements: Announcement[];
}) {
    const weekAgo = Date.now() - 7 * 24 * 3600 * 1000;

    return (
        <UserLayout title="Pengumuman" back={beranda.url()}>
            {announcements.length === 0 ? (
                <EmptyState
                    title="Belum ada pengumuman"
                    description="Pengumuman dari sekolah, wali kelas, dan pembina akan tampil di sini."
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
                                        {SOURCES[item.target_type]} ·{' '}
                                        {formatDistanceToNow(
                                            parseISO(item.created_at),
                                            { addSuffix: true, locale: id },
                                        )}
                                    </p>
                                    {parseISO(item.created_at).getTime() >
                                        weekAgo && (
                                        <Chip tone="keterangan" label="Baru" />
                                    )}
                                </div>
                                <h2 className="text-label-lg">{item.title}</h2>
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
                                        <img
                                            src={item.image}
                                            alt={`Gambar ${item.title}`}
                                            loading="lazy"
                                            decoding="async"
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
