import { Form, Link, router } from '@inertiajs/react';
import {
    addMonths,
    eachDayOfInterval,
    endOfMonth,
    endOfWeek,
    format,
    isSameMonth,
    isToday,
    parseISO,
    startOfMonth,
    startOfWeek,
} from 'date-fns';
import { id } from 'date-fns/locale';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Segmented } from '@/components/user/form';
import { Chip, Panel, shortDate } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { destroy, index, store } from '@/routes/panel/calendar';

type EventType = 'libur' | 'cuti_bersama' | 'kokurikuler';
type CalendarEvent = {
    id: number;
    date: string;
    type: EventType;
    description: string;
};

const TYPES: Record<
    EventType,
    [string, 'pelanggaran' | 'perhatian' | 'keterangan', string]
> = {
    libur: [
        'Libur',
        'pelanggaran',
        'bg-status-pelanggaran text-on-status-pelanggaran',
    ],
    cuti_bersama: [
        'Cuti bersama',
        'perhatian',
        'bg-status-perhatian text-on-status-perhatian',
    ],
    kokurikuler: [
        'Kokurikuler',
        'keterangan',
        'bg-status-keterangan text-on-status-keterangan',
    ],
};
const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

/** Kalender akademik (PA-13, FR-DATA-05): libur dan cuti bersama tidak dihitung alpa; sesi kokurikuler hanya pada tanggal kokurikuler. */
export default function Calendar({
    month,
    events,
}: {
    month: string;
    events: CalendarEvent[];
}) {
    const [adding, setAdding] = useState<string | null>(null);
    const [removing, setRemoving] = useState<CalendarEvent | null>(null);
    const first = parseISO(`${month}-01`);
    const days = eachDayOfInterval({
        start: startOfWeek(startOfMonth(first), { weekStartsOn: 1 }),
        end: endOfWeek(endOfMonth(first), { weekStartsOn: 1 }),
    });
    const byDate = events.reduce<Record<string, CalendarEvent[]>>(
        (groups, event) => ({
            ...groups,
            [event.date]: [...(groups[event.date] ?? []), event],
        }),
        {},
    );
    const monthLink = (offset: number) =>
        index.url({
            query: { bulan: format(addMonths(first, offset), 'yyyy-MM') },
        });

    return (
        <UserLayout title="Kalender akademik" panel>
            <div className="flex justify-end">
                <Button
                    type="button"
                    className="min-h-12"
                    onClick={() => setAdding(format(new Date(), 'yyyy-MM-dd'))}
                >
                    <Icon name="add" />
                    Tambah agenda
                </Button>
            </div>

            <div className="grid items-start gap-4 min-[1100px]:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <Panel
                    title={format(first, 'MMMM yyyy', { locale: id })}
                    action={
                        <div className="flex gap-2">
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-12 px-3 min-[600px]:px-4"
                            >
                                <Link
                                    href={monthLink(-1)}
                                    preserveScroll
                                    aria-label="Bulan sebelumnya"
                                >
                                    <Icon
                                        name="chevron_right"
                                        className="rotate-180"
                                    />
                                    <span className="hidden min-[600px]:inline">
                                        Sebelumnya
                                    </span>
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-12 px-3 min-[600px]:px-4"
                            >
                                <Link
                                    href={monthLink(1)}
                                    preserveScroll
                                    aria-label="Bulan berikutnya"
                                >
                                    <span className="hidden min-[600px]:inline">
                                        Berikutnya
                                    </span>
                                    <Icon name="chevron_right" />
                                </Link>
                            </Button>
                        </div>
                    }
                >
                    <div className="grid grid-cols-7 gap-1 text-center text-label-sm text-muted-foreground">
                        {WEEKDAYS.map((day) => (
                            <span key={day} className="py-1">
                                {day}
                            </span>
                        ))}
                    </div>
                    <div className="grid grid-cols-7 gap-1">
                        {days.map((day) => {
                            const key = format(day, 'yyyy-MM-dd');
                            const items = byDate[key] ?? [];
                            const inMonth = isSameMonth(day, first);

                            return (
                                <button
                                    key={key}
                                    type="button"
                                    disabled={!inMonth}
                                    onClick={() => setAdding(key)}
                                    aria-label={`Tambah agenda ${format(day, 'd MMMM', { locale: id })}`}
                                    className={cn(
                                        'flex min-h-14 cursor-pointer flex-col items-stretch gap-0.5 rounded-sm border p-1 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none min-[600px]:min-h-20',
                                        inMonth
                                            ? 'border-border bg-card hover:border-primary'
                                            : 'cursor-default border-transparent bg-background',
                                        isToday(day) &&
                                            'border-2 border-primary bg-accent',
                                    )}
                                >
                                    {inMonth && (
                                        <>
                                            <span
                                                className={cn(
                                                    'text-label-sm',
                                                    day.getDay() === 0 &&
                                                        'text-destructive',
                                                )}
                                            >
                                                {format(day, 'd')}
                                            </span>
                                            {items.map((item) => (
                                                <span
                                                    key={item.id}
                                                    className={cn(
                                                        'truncate rounded-xs px-1 text-[0.6875rem] leading-4 font-semibold',
                                                        TYPES[item.type][2],
                                                    )}
                                                >
                                                    <span className="min-[600px]:hidden">
                                                        •
                                                    </span>
                                                    <span className="hidden min-[600px]:inline">
                                                        {TYPES[item.type][0]}
                                                    </span>
                                                </span>
                                            ))}
                                        </>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                </Panel>

                <Panel title="Agenda bulan ini">
                    {events.length ? (
                        <ul className="flex flex-col gap-2">
                            {events.map((event) => (
                                <li
                                    key={event.id}
                                    className="flex items-start gap-2 rounded-md border border-border bg-background p-3"
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-label-sm text-muted-foreground">
                                                {shortDate(event.date)}
                                            </span>
                                            <Chip
                                                tone={TYPES[event.type][1]}
                                                label={TYPES[event.type][0]}
                                            />
                                        </div>
                                        <p className="mt-1 text-label-lg">
                                            {event.description}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-12 shrink-0 text-destructive"
                                        aria-label={`Hapus ${event.description}`}
                                        onClick={() => setRemoving(event)}
                                    >
                                        <Icon name="delete" />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm font-medium text-muted-foreground">
                            Belum ada agenda bulan ini.
                        </p>
                    )}
                </Panel>
            </div>

            <Dialog
                open={adding !== null}
                onOpenChange={(open) => !open && setAdding(null)}
            >
                <DialogContent>
                    <DialogTitle>Tambah agenda</DialogTitle>
                    <DialogDescription>
                        Libur dan cuti bersama tidak dihitung alpa.
                    </DialogDescription>
                    {adding && (
                        <EventForm
                            date={adding}
                            onDone={() => setAdding(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={removing !== null}
                title={`Hapus agenda ${removing?.description ?? ''}?`}
                description="Tanggal ini kembali menjadi hari biasa."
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
        </UserLayout>
    );
}

function EventForm({ date, onDone }: { date: string; onDone: () => void }) {
    const [type, setType] = useState<EventType>('libur');

    return (
        <Form
            {...store.form()}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="flex flex-col gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="date">Tanggal</Label>
                        <Input
                            id="date"
                            name="date"
                            type="date"
                            defaultValue={date}
                            required
                        />
                        <InputError message={errors.date} />
                    </div>
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">
                            Jenis
                        </span>
                        <Segmented
                            name="type"
                            value={type}
                            onChange={setType}
                            options={[
                                ['libur', 'Libur'],
                                ['cuti_bersama', 'Cuti bersama'],
                                ['kokurikuler', 'Kokurikuler'],
                            ]}
                        />
                        <InputError message={errors.type} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="description">Keterangan</Label>
                        <Input
                            id="description"
                            name="description"
                            maxLength={150}
                            required
                            placeholder="Contoh: Hari Raya Natal"
                        />
                        <InputError message={errors.description} />
                    </div>
                    <Button disabled={processing} className="min-h-12">
                        {processing && <Spinner />}
                        Simpan agenda
                    </Button>
                </>
            )}
        </Form>
    );
}
