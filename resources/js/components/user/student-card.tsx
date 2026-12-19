import { useState } from 'react';
import type { CSSProperties } from 'react';
import { Icon } from '@/components/icon';
import type { StudentCard as Card } from '@/types/app';

// Kartu pelajar fisik UPT SMAN 6 Luwu Utara. Semua ukuran dalam cqw agar
// tata letaknya sama seperti kartu cetak di lebar layar berapa pun.
const FACE =
    'absolute inset-0 overflow-hidden rounded-[3.2cqw]  shadow-card [backface-visibility:hidden]';
const ARIAL = { fontFamily: 'Arial, Helvetica, sans-serif' };
const DOTS =
    '-.08cqw -.08cqw 0 #fff, .08cqw -.08cqw 0 #fff, -.08cqw .08cqw 0 #fff, .08cqw .08cqw 0 #fff';

function Logo({ src, className }: { src: string | null; className: string }) {
    // shortcut: tanpa berkas logo provinsi tampil lingkaran ikon sekolah; taruh logo di public/images/logo-provinsi.png.
    return src ? (
        <img
            src={src}
            alt=""
            width={120}
            height={120}
            className={`${className} object-contain`}
        />
    ) : (
        <span
            aria-hidden="true"
            className={`${className} inline-flex items-center justify-center rounded-full border-[0.4cqw] border-[#23913C] bg-white/70 text-[#23913C] [&_.icon]:text-[6cqw]`}
        >
            <Icon name="school" />
        </span>
    );
}

function Front({ card, hidden }: { card: Card; hidden: boolean }) {
    const { school } = card;
    const rows: [string, string | null][] = [
        ['No. Induk', card.nis],
        ['NISN', card.nisn],
        ['Nama', card.name.toUpperCase()],
        // Tanda hubung tak terputus agar tanggal lahir tidak pecah baris.
        ['TTL', card.birth?.replace(/-/g, '\u2011') ?? null],
        ['Agama', card.religion],
        ['Alamat', card.address],
    ];

    return (
        <div
            aria-hidden={hidden}
            inert={hidden}
            style={ARIAL}
            className={`${FACE} bg-white text-[#1b1f2a]`}
        >
            <svg
                aria-hidden="true"
                viewBox="0 0 1000 631"
                preserveAspectRatio="none"
                className="absolute inset-0 size-full"
            >
                <path
                    fill="#C4E8F6"
                    d="M0 0H1000V168C880 186 720 158 560 178 420 196 320 186 268 214 236 270 250 420 236 520 228 580 244 612 272 631H0Z"
                />
                <path fill="#93D4EF" d="M0 452C96 440 170 520 236 631H0Z" />
            </svg>

            <div className="relative flex items-center gap-[2cqw] px-[3cqw] pt-[2.2cqw]">
                <Logo src={school.logo} className="size-[13cqw] shrink-0" />
                <div className="min-w-0 flex-1 text-center leading-[1.15]">
                    <p
                        className="text-[2.7cqw] font-bold tracking-[0.02em] text-[#23913C] [text-shadow:var(--dots)]"
                        style={{ '--dots': DOTS } as CSSProperties}
                    >
                        {school.agency}
                    </p>
                    <p
                        className="text-[5.4cqw] font-black tracking-[0.01em] text-[#E8403F] [text-shadow:var(--dots)]"
                        style={{ '--dots': DOTS } as CSSProperties}
                    >
                        {school.title}
                    </p>
                    <p className="text-[2.25cqw] font-semibold">
                        Alamat {school.address}
                    </p>
                </div>
            </div>
            <div
                aria-hidden="true"
                className="relative mx-[3cqw] mt-[1.2cqw] ml-[17.5cqw] border-t-[0.7cqw] border-double border-[#2b2b2b]"
            />

            <div className="relative mt-[1.6cqw] flex gap-[3cqw] pl-[4.5cqw]">
                {/* shortcut: siluet menggantikan pasfoto sampai foto siswa dikumpulkan. */}
                <div
                    aria-hidden="true"
                    className="flex h-[27cqw] w-[21cqw] shrink-0 items-end justify-center overflow-hidden bg-[#E23B33] text-white/85 [&_.icon]:text-[24cqw]"
                >
                    <Icon name="person" className="-mb-[3cqw]" />
                </div>
                <dl className="grid w-[40cqw] grid-cols-[auto_auto_1fr] content-start gap-x-[1cqw] gap-y-[0.35cqw] text-[2.4cqw] leading-[1.25] font-semibold">
                    {rows.map(([label, value]) => (
                        <div key={label} className="contents">
                            <dt>{label}</dt>
                            <dd aria-hidden="true">:</dd>
                            <dd
                                className={`break-words ${label === 'Alamat' ? 'line-clamp-3' : 'line-clamp-2'} ${label === 'Nama' ? 'font-bold' : ''}`}
                            >
                                {value ?? '-'}
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>

            <div className="absolute right-[3cqw] bottom-[2.4cqw] w-[28cqw] text-center text-[2cqw] leading-[1.3] font-semibold">
                <p className="whitespace-nowrap">
                    {school.place}, {school.date ?? '.................'}
                </p>
                <p>Kepala Sekolah</p>
                <p className="mt-[5cqw] truncate font-bold underline underline-offset-[0.4cqw]">
                    {school.principal ??
                        '......................................'}
                </p>
                <p className="truncate">
                    NIP.{' '}
                    {school.principal_nip ?? '..............................'}
                </p>
            </div>
        </div>
    );
}

function Back({ card, hidden }: { card: Card; hidden: boolean }) {
    const { school } = card;
    const length =
        (school.vision ?? '').length + school.missions.join('').length;
    // shortcut: ukuran huruf mengecil per panjang teks agar visi misi muat satu sisi; uji lagi bila misi lebih dari 7 butir.
    const size =
        length > 560
            ? 'text-[2cqw]'
            : length > 360
              ? 'text-[2.3cqw]'
              : 'text-[2.7cqw]';
    const mark =
        'bg-white/80 px-[0.6cqw] [box-decoration-break:clone] [-webkit-box-decoration-break:clone]';

    return (
        <div
            aria-hidden={hidden}
            inert={hidden}
            style={ARIAL}
            className={`${FACE} [transform:rotateY(180deg)] bg-[linear-gradient(125deg,#F3B8CB_0%,#3D7BD6_32%,#2A62C8_68%,#A8DAF6_100%)] text-[#0B1A4A]`}
        >
            <div
                aria-hidden="true"
                className="absolute inset-0 bg-[radial-gradient(rgba(255,255,255,.4)_0.32cqw,transparent_0.4cqw)] [mask-image:linear-gradient(100deg,#000_0%,transparent_45%,transparent_60%,#000_100%)] [background-size:1.7cqw_1.7cqw]"
            />
            {school.logo && (
                <img
                    src={school.logo}
                    alt=""
                    width={120}
                    height={120}
                    className="absolute top-1/2 left-[4cqw] size-[34cqw] -translate-y-1/3 object-contain opacity-15"
                />
            )}
            <div
                aria-hidden="true"
                className="relative h-[4.2cqw] bg-[#1F8A3B]"
            />
            <div aria-hidden="true" className="relative h-[1.1cqw] bg-yellow" />
            <p className="absolute top-[5.3cqw] right-0 bg-[#1F8A3B] py-[1cqw] pr-[3cqw] pl-[6cqw] text-[3.6cqw] font-bold tracking-[0.03em] text-white [clip-path:polygon(4cqw_0,100%_0,100%_100%,0_100%)]">
                VISI &amp; MISI :
            </p>

            <div
                className={`relative px-[4cqw] pt-[9cqw] leading-[1.55] font-bold ${size}`}
            >
                {school.vision || school.missions.length ? (
                    <>
                        <p className="text-[1.15em] italic">Visi</p>
                        <p className="mb-[1.2cqw]">
                            <span className={mark}>{school.vision ?? '-'}</span>
                        </p>
                        <p className="text-[1.15em] italic">Misi</p>
                        <ol>
                            {school.missions.map((mission, i) => (
                                <li key={i} className="flex gap-[1cqw]">
                                    <span className={`${mark} h-fit shrink-0`}>
                                        {i + 1}).
                                    </span>
                                    <span>
                                        <span className={mark}>{mission}</span>
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </>
                ) : (
                    <p className="pt-[8cqw] text-center">
                        <span className={mark}>
                            Visi dan misi sekolah belum diisi.
                        </span>
                    </p>
                )}
            </div>
        </div>
    );
}

/** Kartu pelajar di profil siswa: depan data siswa, ketuk untuk membalik ke visi dan misi. */
export function StudentCard({ card }: { card: Card }) {
    const [back, setBack] = useState(false);

    return (
        <section aria-label="Kartu pelajar" className="flex flex-col gap-2">
            <div className="@container relative aspect-[85.6/54] w-full [perspective:1600px]">
                <div
                    className={`relative size-full transition-transform duration-700 ease-out [transform-style:preserve-3d] motion-reduce:transition-none ${back ? '[transform:rotateY(180deg)]' : ''}`}
                >
                    <Front card={card} hidden={back} />
                    <Back card={card} hidden={!back} />
                </div>
                <button
                    type="button"
                    onClick={() => setBack((value) => !value)}
                    aria-pressed={back}
                    aria-label={
                        back
                            ? 'Balik ke sisi depan kartu'
                            : 'Balik kartu untuk melihat visi dan misi'
                    }
                    className="absolute inset-0 z-10 cursor-pointer rounded-[3.2cqw] outline-none focus-visible:ring-4 focus-visible:ring-ring"
                />
            </div>
            <p className="flex items-center justify-center gap-1.5 text-label-md text-muted-foreground">
                <Icon name="swap_horiz" className="text-lg" />
                Ketuk kartu untuk melihat{' '}
                {back ? 'sisi depan' : 'visi dan misi'}
            </p>
        </section>
    );
}
