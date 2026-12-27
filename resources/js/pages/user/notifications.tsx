import { Link, usePage } from '@inertiajs/react';
import { format, isToday, isYesterday, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { Icon } from '@/components/icon';
import { EmptyState } from '@/components/user/ui';
import { ATTENDING_ROLES } from '@/layouts/panel-nav';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type Notification = {
    id: string;
    title: string;
    body: string;
    url: string | null;
    read: boolean;
    created_at: string;
};

/** Notifikasi dikelompokkan per hari (PU-14). Semua tersimpan di sini walau web push tidak sampai (FR-NOTIF-03). */
export default function Notifications({
    notifications,
}: {
    notifications: Notification[];
}) {
    const { roles } = usePage().props.auth;
    const groups: [string, Notification[]][] = [
        [
            'Hari ini',
            notifications.filter((n) => isToday(parseISO(n.created_at))),
        ],
        [
            'Kemarin',
            notifications.filter((n) => isYesterday(parseISO(n.created_at))),
        ],
        [
            'Sebelumnya',
            notifications.filter(
                (n) =>
                    !isToday(parseISO(n.created_at)) &&
                    !isYesterday(parseISO(n.created_at)),
            ),
        ],
    ];

    return (
        <UserLayout
            title="Notifikasi"
            back={dashboard.url()}
            width="narrow"
            // Admin dan pembina luar tidak punya menu absen, jadi menunya tetap menu panel.
            panel={!roles.some((role) => ATTENDING_ROLES.includes(role))}
        >
            {notifications.length === 0 ? (
                <EmptyState
                    title="Belum ada notifikasi"
                    description="Pengingat absen dan kabar pengajuan akan tampil di sini."
                />
            ) : (
                groups
                    .filter(([, items]) => items.length > 0)
                    .map(([label, items]) => (
                        <section
                            key={label}
                            aria-label={label}
                            className="flex flex-col gap-2"
                        >
                            <h2 className="text-label-md text-muted-foreground">
                                {label}
                            </h2>
                            <ul className="overflow-hidden rounded-lg border border-border bg-card shadow-card">
                                {items.map((item) => (
                                    <li
                                        key={item.id}
                                        className="border-b border-border last:border-b-0"
                                    >
                                        <Row
                                            item={item}
                                            today={
                                                label === 'Hari ini' ||
                                                label === 'Kemarin'
                                            }
                                        />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))
            )}
        </UserLayout>
    );
}

function Row({ item, today }: { item: Notification; today: boolean }) {
    const when = format(parseISO(item.created_at), today ? 'HH:mm' : 'd MMM', {
        locale: id,
    });
    const content = (
        <>
            <span className="relative inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                <Icon name="notifications" />
                {!item.read && (
                    <span className="absolute -top-0.5 -right-0.5 size-2.5 rounded-full border-2 border-card bg-primary" />
                )}
            </span>
            <span className="min-w-0 flex-1">
                <span className="flex items-start justify-between gap-2">
                    <span
                        className={cn(
                            'text-label-lg',
                            !item.read && 'text-primary',
                        )}
                    >
                        {item.title}
                    </span>
                    <span className="shrink-0 text-sm font-medium text-muted-foreground tabular-nums">
                        {when}
                    </span>
                </span>
                <span className="block text-base">{item.body}</span>
                {!item.read && <span className="sr-only">Belum dibaca</span>}
            </span>
        </>
    );

    return item.url ? (
        <Link
            href={item.url}
            className="flex gap-3 p-4 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
        >
            {content}
        </Link>
    ) : (
        <div className="flex gap-3 p-4">{content}</div>
    );
}
