import { cn } from '@/lib/utils';

type Shape = 'daftar' | 'tabel' | 'dasbor' | 'formulir';

// Bentuk kerangka mengikuti halaman tujuan; yang tidak cocok memakai daftar kartu.
const SHAPES: [RegExp, Shape][] = [
    [/^\/dashboard$/, 'dasbor'],
    [
        /^\/(settings|pengajuan\/buat|profil\/kata-sandi|kelas\/(koreksi|pengumuman)|panel\/(pengaturan|pengumuman))/,
        'formulir',
    ],
    [/^\/(panel|kelas\/rekap)/, 'tabel'],
];

function Bar({ className }: { className: string }) {
    return <span className={cn('block rounded-sm bg-border', className)} />;
}

function Card({ className }: { className?: string }) {
    return (
        <div
            className={cn(
                'flex items-center gap-3 rounded-lg border border-border bg-card p-4 shadow-card',
                className,
            )}
        >
            <Bar className="size-10 shrink-0 rounded-md" />
            <div className="grid flex-1 gap-2">
                <Bar className="h-4 w-2/3" />
                <Bar className="h-3 w-2/5" />
            </div>
        </div>
    );
}

const times = (count: number) => Array.from({ length: count }, (_, i) => i);

const CONTENT: Record<Shape, () => React.ReactNode> = {
    daftar: () => (
        <>
            <div className="h-40 rounded-xl border border-border bg-card p-4 shadow-card">
                <Bar className="h-4 w-1/3" />
                <Bar className="mt-3 h-7 w-3/5" />
                <Bar className="mt-6 h-10 w-full rounded-md" />
            </div>
            <div className="grid gap-4 min-[1100px]:grid-cols-2">
                {times(4).map((i) => (
                    <Card key={i} />
                ))}
            </div>
        </>
    ),
    tabel: () => (
        <>
            <div className="flex flex-wrap gap-3">
                <Bar className="h-13 min-w-48 flex-1 rounded-md" />
                <Bar className="h-13 w-32 rounded-md" />
            </div>
            {/* Di ponsel tabel panel tampil sebagai deretan kartu. */}
            <div className="grid gap-3 min-[600px]:hidden">
                {times(6).map((i) => (
                    <Card key={i} />
                ))}
            </div>
            <div className="hidden overflow-hidden rounded-lg border border-border bg-card shadow-card min-[600px]:block">
                <div className="h-12 bg-background" />
                {times(7).map((i) => (
                    <div
                        key={i}
                        className="flex h-16 items-center gap-4 border-t border-border px-4"
                    >
                        <Bar className="h-4 flex-[2]" />
                        <Bar className="h-4 flex-1" />
                        <Bar className="h-4 flex-1" />
                        <Bar className="h-7 w-16" />
                    </div>
                ))}
            </div>
        </>
    ),
    dasbor: () => (
        <>
            <div className="grid grid-cols-2 gap-4 min-[840px]:grid-cols-4">
                {times(4).map((i) => (
                    <Card key={i} />
                ))}
            </div>
            <div className="grid gap-4 min-[1100px]:grid-cols-2">
                {times(2).map((i) => (
                    <div
                        key={i}
                        className="h-64 rounded-lg border border-border bg-card p-4 shadow-card"
                    >
                        <Bar className="h-5 w-2/5" />
                        <Bar className="mt-6 h-40 w-full rounded-md" />
                    </div>
                ))}
            </div>
        </>
    ),
    formulir: () => (
        <div className="grid gap-5 rounded-lg border border-border bg-card p-4 shadow-card">
            {times(4).map((i) => (
                <div key={i} className="grid gap-2">
                    <Bar className="h-4 w-32" />
                    <Bar className="h-13 w-full rounded-md" />
                </div>
            ))}
            <Bar className="h-13 w-40 rounded-md" />
        </div>
    ),
};

/** Kerangka abu muda selama halaman tujuan dimuat (DESIGN.md: berbentuk sama dengan kartu, tanpa pemintal). */
export function PageSkeleton({ path }: { path: string }) {
    const shape =
        SHAPES.find(([pattern]) => pattern.test(path))?.[1] ?? 'daftar';

    return (
        <div
            role="status"
            className="flex animate-pulse flex-col gap-4 [animation-delay:150ms]"
        >
            <span className="sr-only">Memuat halaman</span>
            {CONTENT[shape]()}
        </div>
    );
}
