import { Icon } from '@/components/icon';
import type { IdentityCard as Card } from '@/types/app';

const TITLES = {
    siswa: 'Kartu Pelajar',
    guru: 'Kartu Guru',
    pegawai: 'Kartu Pegawai',
};

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter((word) => /^[A-Za-z]/.test(word))
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
}

/**
 * Kartu pelajar SMAN 6 Luwu Utara di beranda.
 * shortcut: inisial nama menggantikan pasfoto karena foto siswa belum dikumpulkan; ganti dengan <img> bila tersedia.
 */
export function IdentityCard({ card }: { card: Card }) {
    const idLabel = card.kind === 'siswa' ? 'NISN' : 'NIP';

    return (
        <section
            aria-label={TITLES[card.kind]}
            className="overflow-hidden rounded-xl border border-border bg-card shadow-card"
        >
            <div className="flex items-center gap-3 bg-primary px-4 py-3 text-primary-foreground">
                <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-yellow text-navy">
                    <Icon name="school" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="text-label-sm tracking-wide uppercase opacity-90">
                        {TITLES[card.kind]}
                    </p>
                    <p className="truncate text-headline-sm">
                        SMA Negeri 6 Luwu Utara
                    </p>
                </div>
            </div>
            <div className="h-1.5 bg-yellow" aria-hidden="true" />

            <div className="flex gap-3 p-4 min-[360px]:gap-4">
                <div
                    aria-hidden="true"
                    className="flex h-20 w-14 shrink-0 items-center justify-center rounded-md border border-border bg-accent text-headline-lg text-primary min-[360px]:h-24 min-[360px]:w-[4.5rem]"
                >
                    {initials(card.name)}
                </div>
                <dl className="grid min-w-0 flex-1 grid-cols-[auto_1fr] content-start gap-x-3 gap-y-1 text-sm">
                    <dt className="sr-only">Nama</dt>
                    <dd className="col-span-2 truncate text-headline-sm">
                        {card.name}
                    </dd>
                    <dt className="font-medium text-muted-foreground">
                        {idLabel}
                    </dt>
                    <dd className="truncate font-semibold tabular-nums">
                        {card.identifier}
                    </dd>
                    {card.kind === 'siswa' && (
                        <>
                            <dt className="font-medium text-muted-foreground">
                                Kelas
                            </dt>
                            <dd className="truncate font-semibold">
                                {card.class ?? 'Belum diatur'}
                            </dd>
                        </>
                    )}
                    {card.academic_year && (
                        <>
                            <dt className="font-medium text-muted-foreground">
                                Tahun ajaran
                            </dt>
                            <dd className="truncate font-semibold">
                                {card.academic_year}
                            </dd>
                        </>
                    )}
                </dl>
            </div>
        </section>
    );
}
