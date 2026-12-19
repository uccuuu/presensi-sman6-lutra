import { Link } from '@inertiajs/react';
import { formatDistanceToNow, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { Icon } from '@/components/icon';
import { EmptyState } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { beranda } from '@/routes';

type Notification = {
    id: string;
    title: string;
    body: string;
    url: string | null;
    read: boolean;
    created_at: string;
};

/** Semua notifikasi tersimpan di sini walau web push tidak sampai (FR-NOTIF-03). */
export default function Notifications({
    notifications,
}: {
    notifications: Notification[];
}) {
    return (
        <UserLayout title="Notifikasi" back={beranda.url()} width="narrow">
            {notifications.length === 0 ? (
                <EmptyState
                    title="Belum ada notifikasi"
                    description="Pengingat absen dan kabar pengajuan akan tampil di sini."
                />
            ) : (
                <ul className="flex flex-col gap-2">
                    {notifications.map((item) => {
                        const body = (
                            <>
                                <span
                                    className={cn(
                                        'mt-1.5 size-2.5 shrink-0 rounded-full',
                                        item.read
                                            ? 'bg-transparent'
                                            : 'bg-primary',
                                    )}
                                    aria-hidden="true"
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="block text-label-lg">
                                        {item.title}
                                    </span>
                                    <span className="block text-base">
                                        {item.body}
                                    </span>
                                    <span className="mt-1 block text-sm font-medium text-muted-foreground">
                                        {formatDistanceToNow(
                                            parseISO(item.created_at),
                                            { addSuffix: true, locale: id },
                                        )}
                                        {!item.read && (
                                            <span className="sr-only">
                                                {' '}
                                                · belum dibaca
                                            </span>
                                        )}
                                    </span>
                                </span>
                            </>
                        );

                        return (
                            <li key={item.id}>
                                {item.url ? (
                                    <Link
                                        href={item.url}
                                        className="flex gap-3 rounded-lg border border-border bg-card p-4 shadow-card hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        {body}
                                        <Icon
                                            name="chevron_right"
                                            className="self-center text-muted-foreground"
                                        />
                                    </Link>
                                ) : (
                                    <div className="flex gap-3 rounded-lg border border-border bg-card p-4 shadow-card">
                                        {body}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </UserLayout>
    );
}
