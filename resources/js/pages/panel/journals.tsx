import { useRef, useState } from 'react';
import { Field } from '@/components/field';
import { Pagination, applyFilters } from '@/components/panel/ui';
import type { Paginated } from '@/components/panel/ui';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/user/form';
import { Chip, EmptyState, Panel, shortDate } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { index } from '@/routes/panel/journals';

type Journal = {
    id: number;
    date: string;
    period: number;
    teacher: string;
    class: string;
    subject: string | null;
    material: string;
    notes: string | null;
    /** Guru yang digantikan, bila ditulis guru pengganti. */
    replacing: string | null;
};
type Filters = {
    guru?: number | null;
    kelas?: number | null;
    dari: string;
    sampai: string;
};

/** Jurnal mengajar seluruh guru, hanya baca (PA-05, FR-JRN-03). */
export default function Journals({
    journals,
    filters,
    teachers,
    classes,
}: {
    journals: Paginated<Journal>;
    filters: Filters;
    teachers: { id: number; name: string }[];
    classes: { id: number; name: string }[];
}) {
    const [selectedId, setSelectedId] = useState(journals.data[0]?.id ?? null);
    const selected =
        journals.data.find((journal) => journal.id === selectedId) ??
        journals.data[0];
    const detail = useRef<HTMLDivElement>(null);
    const go = (changes: Partial<Filters>) =>
        applyFilters(index.url(), { ...filters, ...changes });

    return (
        <UserLayout title="Jurnal mengajar" panel>
            <Panel>
                <div className="grid grid-cols-2 gap-3 min-[1100px]:grid-cols-4">
                    <div className="col-span-2 grid gap-2 min-[600px]:col-span-1">
                        <Label htmlFor="guru">Guru</Label>
                        <Select
                            id="guru"
                            value={filters.guru ?? ''}
                            onChange={(event) =>
                                go({ guru: Number(event.target.value) || null })
                            }
                        >
                            <option value="">Semua guru</option>
                            {teachers.map((teacher) => (
                                <option key={teacher.id} value={teacher.id}>
                                    {teacher.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <div className="col-span-2 grid gap-2 min-[600px]:col-span-1">
                        <Label htmlFor="kelas">Kelas</Label>
                        <Select
                            id="kelas"
                            value={filters.kelas ?? ''}
                            onChange={(event) =>
                                go({
                                    kelas: Number(event.target.value) || null,
                                })
                            }
                        >
                            <option value="">Semua kelas</option>
                            {classes.map((schoolClass) => (
                                <option
                                    key={schoolClass.id}
                                    value={schoolClass.id}
                                >
                                    {schoolClass.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <Field id="dari" label="Dari tanggal">
                        <Input
                            id="dari"
                            type="date"
                            value={filters.dari}
                            className="h-13"
                            onChange={(event) =>
                                event.target.value &&
                                go({ dari: event.target.value })
                            }
                        />
                    </Field>
                    <Field id="sampai" label="Sampai tanggal">
                        <Input
                            id="sampai"
                            type="date"
                            value={filters.sampai}
                            min={filters.dari}
                            className="h-13"
                            onChange={(event) =>
                                event.target.value &&
                                go({ sampai: event.target.value })
                            }
                        />
                    </Field>
                </div>
            </Panel>

            {journals.total === 0 ? (
                <EmptyState
                    title="Belum ada jurnal"
                    description="Tidak ada jurnal pada pilihan dan rentang tanggal ini."
                />
            ) : (
                <div className="grid items-start gap-4 min-[1100px]:grid-cols-[3fr_2fr]">
                    <div className="overflow-hidden rounded-lg border border-border bg-card shadow-card">
                        <ul className="divide-y divide-border">
                            {journals.data.map((journal) => (
                                <li key={journal.id}>
                                    <button
                                        type="button"
                                        aria-pressed={
                                            selected?.id === journal.id
                                        }
                                        onClick={() => {
                                            setSelectedId(journal.id);
                                            if (window.innerWidth < 1100) {
                                                detail.current?.scrollIntoView({
                                                    behavior: 'smooth',
                                                    block: 'start',
                                                });
                                            }
                                        }}
                                        className={cn(
                                            'grid w-full cursor-pointer grid-cols-[5.5rem_1fr] gap-x-3 gap-y-0.5 px-4 py-3 text-left hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset',
                                            selected?.id === journal.id &&
                                                'bg-accent',
                                        )}
                                    >
                                        <span className="row-span-2 text-sm font-medium">
                                            {shortDate(journal.date)}
                                            <span className="block text-muted-foreground">
                                                Jam ke-{journal.period}
                                            </span>
                                        </span>
                                        <span className="truncate text-label-lg">
                                            {journal.teacher}
                                        </span>
                                        <span className="truncate text-sm font-medium text-muted-foreground">
                                            {journal.class}
                                            {journal.subject
                                                ? ` · ${journal.subject}`
                                                : ''}
                                            {journal.replacing &&
                                                ` · menggantikan ${journal.replacing}`}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                        <Pagination page={journals} noun="jurnal" />
                    </div>

                    <div
                        ref={detail}
                        className="scroll-mt-20 min-[1100px]:sticky min-[1100px]:top-20"
                    >
                        {selected && (
                            <Panel
                                title="Detail jurnal"
                                action={
                                    <Chip
                                        tone="keterangan"
                                        label="Hanya baca"
                                    />
                                }
                            >
                                <dl className="flex flex-col gap-4">
                                    <div>
                                        <dt className="text-label-sm text-muted-foreground">
                                            Guru dan kelas
                                        </dt>
                                        <dd className="text-label-lg">
                                            {selected.teacher} ·{' '}
                                            {selected.class}
                                        </dd>
                                        <dd className="text-sm font-medium text-muted-foreground">
                                            {shortDate(selected.date)} · Jam ke-
                                            {selected.period}
                                            {selected.subject
                                                ? ` · ${selected.subject}`
                                                : ''}
                                        </dd>
                                        {selected.replacing && (
                                            <dd className="text-sm font-medium text-muted-foreground">
                                                Menggantikan{' '}
                                                {selected.replacing}
                                            </dd>
                                        )}
                                    </div>
                                    <div>
                                        <dt className="text-label-sm text-muted-foreground">
                                            Materi pembelajaran
                                        </dt>
                                        <dd className="text-base whitespace-pre-line">
                                            {selected.material}
                                        </dd>
                                    </div>
                                    {selected.notes && (
                                        <div>
                                            <dt className="text-label-sm text-muted-foreground">
                                                Catatan guru
                                            </dt>
                                            <dd className="text-base whitespace-pre-line">
                                                {selected.notes}
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                            </Panel>
                        )}
                    </div>
                </div>
            )}
        </UserLayout>
    );
}
