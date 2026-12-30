import { router } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { ConfirmDialog, DeleteButton } from '@/components/panel/ui';
import { Sender } from '@/components/user/ui';
import { destroy } from '@/routes/announcements';

export type Sent = {
    id: number;
    title: string;
    image: string | null;
    target: string;
    date: string | null;
    /** Terisi untuk admin dan kepala sekolah, yang melihat kiriman semua orang. */
    sender: { name: string; role: string } | null;
    deletable: boolean;
};

/** Pengumuman terakhir kiriman pengguna; yang keliru bisa dihapus dan hilang juga dari penerima. */
export function SentAnnouncements({ sent }: { sent: Sent[] }) {
    const [removing, setRemoving] = useState<Sent | null>(null);

    return (
        <section className="@container flex flex-col gap-3">
            <h2 className="text-headline-sm">Pengumuman terkirim</h2>
            {sent.length === 0 ? (
                <p className="text-sm font-medium text-muted-foreground">
                    Belum ada pengumuman terkirim.
                </p>
            ) : (
                <ul className="grid gap-3 @xl:grid-cols-2 @4xl:grid-cols-3">
                    {sent.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-col justify-between gap-2 rounded-lg border border-border bg-card p-4 shadow-card"
                        >
                            <p className="flex items-start gap-2 text-label-lg">
                                {item.image && (
                                    <Icon
                                        name="photo_camera"
                                        className="text-xl text-primary"
                                        aria-label="Dengan gambar"
                                    />
                                )}
                                <span className="min-w-0 break-words">
                                    {item.title}
                                </span>
                            </p>
                            {item.sender && (
                                <p className="text-sm font-medium text-muted-foreground">
                                    <Sender sender={item.sender} />
                                </p>
                            )}
                            <div className="-mr-2 -mb-2 flex min-h-12 items-center gap-2">
                                <span className="truncate rounded-sm bg-accent px-2 py-1 text-label-sm text-primary">
                                    {item.target}
                                </span>
                                {item.date && (
                                    <span className="shrink-0 text-sm font-medium text-muted-foreground">
                                        {format(
                                            parseISO(item.date),
                                            'd MMM yyyy',
                                            { locale: id },
                                        )}
                                    </span>
                                )}
                                {item.deletable && (
                                    <span className="ml-auto">
                                        <DeleteButton
                                            label={`Hapus pengumuman ${item.title}`}
                                            onClick={() => setRemoving(item)}
                                        />
                                    </span>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <ConfirmDialog
                open={removing !== null}
                title="Hapus pengumuman?"
                description={`"${removing?.title ?? ''}" dihapus dari halaman Pengumuman dan Notifikasi semua penerima.`}
                confirm="Hapus"
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() =>
                    removing &&
                    router.delete(destroy.url(removing.id), {
                        preserveScroll: true,
                        onFinish: () => setRemoving(null),
                    })
                }
            />
        </section>
    );
}
