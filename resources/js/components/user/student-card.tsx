import { useState } from 'react';
import { Icon } from '@/components/icon';
import { SchoolLogo } from '@/components/school-logo';
import type { StudentCard as Card } from '@/types/app';

// Kartu pelajar fisik UPT SMAN 6 Luwu Utara. Semua ukuran dalam cqw agar
// tata letaknya sama seperti kartu cetak di lebar layar berapa pun.
const FACE =
    'absolute inset-0 overflow-hidden rounded-[3.2cqw] shadow-card [backface-visibility:hidden]';
const ARIAL = { fontFamily: 'Arial, Helvetica, sans-serif' };

// Garis tepi tipis di sekeliling huruf kop, seperti cetakan kartu.
const outline = (color: string) =>
    [
        '-.1cqw -.1cqw',
        '.1cqw -.1cqw',
        '-.1cqw .1cqw',
        '.1cqw .1cqw',
        '0 .13cqw',
        '0 -.13cqw',
    ]
        .map((offset) => `${offset} 0 ${color}`)
        .join(', ');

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
            className={`${FACE} bg-white text-[#151515]`}
        >
            {/* Latar biru muda: kop, tepi kiri, dan tepi bawah di bawah pasfoto seperti kartu cetak. */}
            <div
                aria-hidden="true"
                className="absolute inset-x-0 top-0 h-[20.2cqw] bg-[linear-gradient(180deg,#A3DAF2_0%,#CFEDF9_45%,#F1FAFD_100%)]"
            />
            <div
                aria-hidden="true"
                className="absolute top-[20.2cqw] bottom-0 left-0 w-[1.4cqw] bg-[#BFE5F6]"
            />
            <div
                aria-hidden="true"
                className="absolute bottom-0 left-0 h-[3.6cqw] w-[30cqw] rounded-tr-[3cqw] bg-[linear-gradient(180deg,#CBEAF7,#A4DAF1)]"
            />

            <SchoolLogo className="absolute top-[1.6cqw] left-[3cqw] h-[13.4cqw] w-auto" />
            <div className="absolute top-[2.6cqw] right-[6cqw] left-[17cqw] text-center leading-[1.05] font-bold">
                <p
                    className="text-[3cqw] tracking-[0.01em] text-[#5DAE3B]"
                    style={{ textShadow: outline('#F7E65C') }}
                >
                    {school.agency}
                </p>
                {/* Huruf kop kartu cetak tebal dan rapat; Arial dirapatkan agar lebarnya sama. */}
                <p
                    className="mt-[0.6cqw] flex justify-center text-[6.3cqw] font-black tracking-[0.005em] text-[#F25473]"
                    style={{ textShadow: outline('#fff') }}
                >
                    <span className="shrink-0 scale-x-[0.84] whitespace-nowrap">
                        {school.title}
                    </span>
                </p>
            </div>
            <p className="absolute top-[16cqw] right-[1.6cqw] left-[3.4cqw] truncate text-[2.9cqw] leading-none font-bold tracking-[-0.015em]">
                Alamat {school.address}
            </p>
            <div
                aria-hidden="true"
                className="absolute inset-x-0 top-[20.2cqw] h-[1.05cqw] border-y-[0.32cqw] border-[#2E2E2E]"
            />

            {/* shortcut: siluet menggantikan pasfoto sampai foto siswa dikumpulkan. */}
            <div
                aria-hidden="true"
                className="absolute top-[23.2cqw] left-[1.3cqw] flex h-[36cqw] w-[25.6cqw] items-end justify-center overflow-hidden bg-[linear-gradient(180deg,#EF5257_0%,#E2393F_100%)] text-white/85 [&_.icon]:text-[27cqw]"
            >
                <Icon name="person" className="-mb-[3.6cqw]" />
            </div>

            <div className="absolute top-[23.4cqw] right-[1.6cqw] bottom-[0.9cqw] left-[26.6cqw] flex flex-col">
                <dl className="grid grid-cols-[16.2cqw_auto_1fr] content-start gap-x-[0.7cqw] gap-y-[0.75cqw] text-[2.55cqw] leading-[1.2] font-bold tracking-[-0.015em]">
                    {rows.map(([label, value]) => (
                        <div key={label} className="contents">
                            <dt>{label}</dt>
                            <dd aria-hidden="true">:</dd>
                            <dd className="line-clamp-2 break-words">
                                {value ?? '-'}
                            </dd>
                        </div>
                    ))}
                </dl>

                <div className="mt-auto ml-[38.4cqw] pt-[0.6cqw] text-[2.2cqw] leading-[1.15] font-bold tracking-[-0.01em]">
                    <p className="whitespace-nowrap">
                        {school.place}, {school.date ?? '.................'}
                    </p>
                    <p>Kepala Sekolah</p>
                    <p className="mt-[3.4cqw] truncate underline underline-offset-[0.35cqw]">
                        {school.principal ??
                            '......................................'}
                    </p>
                    <p className="truncate">
                        NIP.{' '}
                        {school.principal_nip ??
                            '..............................'}
                    </p>
                </div>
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
            {/* Logo sekolah samar di belakang teks visi dan misi. */}
            <img
                src="/images/logo-sekolah.png"
                alt=""
                width={109}
                height={114}
                className="absolute top-[56%] left-1/2 h-[44cqw] w-auto -translate-1/2 opacity-[0.16]"
            />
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
