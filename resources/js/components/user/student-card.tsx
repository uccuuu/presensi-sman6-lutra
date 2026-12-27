import { useLayoutEffect, useRef, useState } from 'react';
import { StudentFigure } from '@/components/school-illustration';
import { SchoolLogo } from '@/components/school-logo';
import type { SignatureBlock as Block, StudentCard as Card } from '@/types/app';

// Kartu pelajar fisik UPT SMAN 6 Luwu Utara. Semua ukuran dalam cqw agar
// tata letaknya sama seperti kartu cetak di lebar layar berapa pun.
const FACE =
    'absolute inset-0 overflow-hidden rounded-[3.2cqw] shadow-card [backface-visibility:hidden]';
// Arimo lebih dulu: ukuran hurufnya sama dengan Arial, sehingga kop sama persis di Android, iPhone, dan laptop.
const ARIAL = { fontFamily: 'Arimo, Arial, Helvetica, sans-serif' };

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

// Kilau cahaya yang menyapu permukaan kartu saat dibalik (dianimasikan dari StudentCard).
function Sheen() {
    return (
        <span
            data-sheen
            aria-hidden="true"
            className="pointer-events-none absolute inset-0 z-20 bg-[linear-gradient(105deg,transparent_30%,rgba(255,255,255,.7)_47%,rgba(255,255,255,.15)_53%,transparent_70%)] opacity-0"
        />
    );
}

// Skala huruf (paling besar 1) agar satu baris teks muat di lebar kotaknya, bukan dipotong "...".
function useFitScale<Box extends HTMLElement>(text: string) {
    const box = useRef<Box>(null);
    const line = useRef<HTMLSpanElement>(null);
    const [scale, setScale] = useState(1);

    useLayoutEffect(() => {
        let current = 1;
        const fit = () => {
            if (box.current && line.current) {
                // Lebar alami = lebar sekarang dibagi skala sekarang.
                const natural = line.current.scrollWidth / current;
                // Cadangan 2% untuk pembulatan piksel dan garis tebal huruf (text-stroke).
                current = Math.min(
                    1,
                    (box.current.clientWidth * 0.98) / natural,
                );
                setScale(current);
            }
        };
        fit();
        // Hitung ulang saat lebar kotak berubah, saat lebar teks berubah (font Arimo baru selesai
        // dimuat di HP), dan setelah semua font siap.
        const observer = new ResizeObserver(fit);
        [box.current, line.current].forEach((el) => el && observer.observe(el));
        let alive = true;
        void document.fonts?.ready.then(() => alive && fit());

        return () => {
            alive = false;
            observer.disconnect();
        };
    }, [text]);

    return { box, line, scale };
}

function FitLine({
    children,
    className,
    size,
}: {
    children: string;
    className: string;
    size: number;
}) {
    const { box, line, scale } = useFitScale<HTMLParagraphElement>(children);

    return (
        <p
            ref={box}
            className={`flex items-end overflow-hidden whitespace-nowrap ${className}`}
            style={{ height: `${size}cqw` }}
        >
            <span ref={line} style={{ fontSize: `${size * scale}cqw` }}>
                {children}
            </span>
        </p>
    );
}

// Isian biodata satu baris: huruf mengecil bila isinya panjang (nama, tempat lahir),
// agar tinggi biodata tetap dan tidak menabrak blok tanda tangan di bawahnya.
function FitCell({ children }: { children: string }) {
    const { box, line, scale } = useFitScale<HTMLSpanElement>(children);

    return (
        <span ref={box} className="block overflow-hidden whitespace-nowrap">
            <span
                ref={line}
                className="inline-block"
                style={{ fontSize: `${scale}em` }}
            >
                {children}
            </span>
        </span>
    );
}

/**
 * Blok tanda tangan kepala sekolah; ukurannya dalam cqw, jadi pratinjau di Pengaturan sama persis dengan kartunya.
 * Seperti surat dinas, stempel menutupi bagian kiri tanda tangan dan keduanya boleh menyentuh nama di bawahnya.
 */
export function SignatureBlock({ block }: { block: Block }) {
    return (
        <div
            style={ARIAL}
            className="relative w-max max-w-full text-[2.6cqw] leading-[1.1] font-bold tracking-[-0.01em] text-[#151515]"
        >
            {/* Tempat-tanggal dan jabatan 2,3cqw; nama dan NIP tetap 2,6cqw. Ruang tanda tangan/stempel 4,4cqw. */}
            <p className="text-[2.3cqw] whitespace-nowrap">
                {block.place}, {block.date ?? '.................'}
            </p>
            <p className="text-[2.3cqw]">Kepala Sekolah</p>
            <p className="mt-[4.4cqw] truncate underline underline-offset-[0.35cqw]">
                {block.principal ?? '......................................'}
            </p>
            <p className="truncate">
                NIP. {block.principal_nip ?? '..............................'}
            </p>
            {block.signature && (
                <img
                    src={block.signature}
                    alt="Tanda tangan kepala sekolah"
                    draggable={false}
                    className="absolute bottom-[4.2cqw] left-[4.5cqw] h-[7.6cqw] w-[20cqw] object-contain object-left"
                />
            )}
            {block.stamp && (
                <img
                    src={block.stamp}
                    alt="Stempel sekolah"
                    draggable={false}
                    className="absolute bottom-[2.6cqw] left-[-3.4cqw] size-[10.6cqw] object-contain"
                />
            )}
        </div>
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
            {/* Proporsi mengikuti kartu cetak. Prioritas pemilik: tebal dulu, lalu jarak antarhuruf;
                huruf tidak dirapatkan berlebihan. Ditebalkan dengan garis sewarna karena Arimo paling tebal 700. */}
            <div className="absolute top-[3cqw] right-[6cqw] left-[17cqw] text-center leading-[1.05] font-bold">
                <p
                    className="flex justify-center text-[3.6cqw] tracking-[0.04em] text-[#5DAE3B] [-webkit-text-stroke:0.13cqw_#5DAE3B]"
                    style={{ textShadow: outline('#F7E65C') }}
                >
                    <span className="shrink-0 scale-x-[0.88] whitespace-nowrap">
                        {school.agency}
                    </span>
                </p>
                <p
                    className="mt-[0.7cqw] flex justify-center text-[7.1cqw] leading-none tracking-[0.03em] text-[#F25473] [-webkit-text-stroke:0.26cqw_#F25473]"
                    style={{ textShadow: outline('#fff') }}
                >
                    <span className="shrink-0 scale-x-[0.72] whitespace-nowrap">
                        {school.title}
                    </span>
                </p>
            </div>
            <FitLine
                size={3.25}
                className="absolute top-[15.9cqw] right-[1.6cqw] left-[3.4cqw] leading-none font-bold tracking-[0.01em] [-webkit-text-stroke:0.08cqw_#151515]"
            >
                {`Alamat ${school.address}`}
            </FitLine>
            <div
                aria-hidden="true"
                className="absolute inset-x-0 top-[20.2cqw] h-[1.05cqw] border-y-[0.32cqw] border-[#2E2E2E]"
            />

            {/* Pas foto 2x3: foto profil pilihan siswa; karakter siswa/siswi bila belum dipasang.
                Jarak foto ke tepi kiri kartu (2,4cqw) sama dengan jarak foto ke biodata. */}
            <div
                aria-hidden="true"
                className="absolute top-[23.2cqw] left-[2.4cqw] flex h-[36cqw] w-[24cqw] overflow-hidden bg-[linear-gradient(180deg,#EF5257_0%,#E2393F_100%)]"
            >
                {card.photo ? (
                    <img
                        src={card.photo}
                        alt=""
                        width={400}
                        height={600}
                        className="size-full object-cover"
                    />
                ) : (
                    // Bingkai kepala sampai dada: karakter digambar lebih besar dari kotak lalu dipotong.
                    <StudentFigure
                        gender={card.gender}
                        className="absolute top-[1.5cqw] left-1/2 h-[78cqw] w-auto max-w-none -translate-x-1/2"
                    />
                )}
            </div>

            <div className="absolute top-[23.4cqw] right-[1.6cqw] bottom-[0.9cqw] left-[28.8cqw]">
                <dl className="grid grid-cols-[14.2cqw_auto_minmax(0,1fr)] content-start gap-x-[0.7cqw] gap-y-[0.45cqw] text-[2.55cqw] leading-[1.2] font-bold tracking-[-0.015em]">
                    {rows.map(([label, value]) => (
                        <div key={label} className="contents">
                            <dt>{label}</dt>
                            <dd aria-hidden="true">:</dd>
                            <dd className="min-w-0">
                                {label === 'Alamat' ? (
                                    <span className="line-clamp-2 break-words">
                                        {value ?? '-'}
                                    </span>
                                ) : (
                                    <FitCell>{value ?? '-'}</FitCell>
                                )}
                            </dd>
                        </div>
                    ))}
                </dl>

                {/* Dipaku ke tepi bawah dan kanan kartu, selebar baris terpanjang: di kanan seperti kartu cetak,
                    dan hanya bergeser ke kiri bila tanggalnya panjang (mis. September). Biodata paling tinggi
                    (alamat dua baris) berakhir tepat di atasnya; NIP 0,9cqw dari tepi bawah. */}
                <div className="absolute right-0 bottom-0 max-w-full">
                    <SignatureBlock block={school} />
                </div>
            </div>
            <Sheen />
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
                src="/images/logo-sekolah.png?v=2"
                alt=""
                width={512}
                height={536}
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
            <Sheen />
        </div>
    );
}

// Balik kartu dengan pegas fisik. Gerakan disimulasikan sekali, lalu dijalankan sebagai
// keyframe rapat (tiap bingkai 60 fps) di GPU, sehingga tetap mulus walau halaman sibuk.
const FPS = 60;
const PERSPECTIVE = 3; // jarak pandang = 3x lebar kartu (lihat [perspective:300cqw])
const TILT = 7; // derajat kemiringan rotateX di puncak putaran

type Frame = { turn: number; tilt: number; scale: number };

function springFrames(): Frame[] {
    // Pegas teredam (rasio redaman 0,78): pantulan kecil sekitar 2-3 derajat lalu diam.
    // Kecepatan awal negatif memberi ancang-ancang kecil ke arah sebaliknya.
    const omega = 9.5;
    const zeta = 0.78;
    const dt = 1 / FPS;
    let x = 0;
    let v = -1.4;
    const frames: Frame[] = [];

    for (let i = 0; i < FPS * 1.4; i++) {
        const turn = x * 180;
        const side = Math.abs(Math.sin((turn * Math.PI) / 180));
        const tilt = TILT * side;
        // Sisi kartu yang mendekat tampak membesar karena perspektif; kecilkan kartu sebanyak itu
        // agar bayangan 3D-nya tidak pernah keluar dari kotak asal (tidak menyentuh header atau tepi layar).
        const near = 1 + side / (2 * PERSPECTIVE);
        const bow =
            1 +
            (Math.sin((tilt * Math.PI) / 180) * 54) / (85.6 * 2 * PERSPECTIVE);
        frames.push({
            turn,
            tilt,
            scale: 0.985 / (near * bow) + 0.015 * (1 - side),
        });

        if (i > FPS * 0.3 && Math.abs(1 - x) < 0.0008 && Math.abs(v) < 0.01) {
            break;
        }

        v += (-(omega * omega) * (x - 1) - 2 * zeta * omega * v) * dt;
        x += v * dt;
    }

    frames.push({ turn: 180, tilt: 0, scale: 1 });

    return frames;
}

const FRAMES = springFrames();
const DURATION = ((FRAMES.length - 1) / FPS) * 1000;

function flip(spin: HTMLElement, shadow: HTMLElement, from: number) {
    spin.animate(
        FRAMES.map(({ turn, tilt, scale }) => ({
            // Kemiringan di sumbu kartu sendiri (setelah rotateY) agar kedalaman tidak terlempar ke atas.
            transform: `scale(${scale.toFixed(4)}) rotateY(${(from + turn).toFixed(2)}deg) rotateX(${tilt.toFixed(2)}deg)`,
        })),
        { duration: DURATION },
    );
    shadow.animate(
        FRAMES.map(({ turn, scale }) => {
            const side = Math.abs(Math.sin((turn * Math.PI) / 180));

            return {
                transform: `scale(${(scale * (1 - 0.3 * side)).toFixed(4)}, ${(1 - 0.4 * side).toFixed(4)})`,
                opacity: 0.55 - 0.3 * side,
            };
        }),
        { duration: DURATION },
    );
    spin.querySelectorAll<HTMLElement>('[data-sheen]').forEach((sheen) =>
        sheen.animate(
            [
                { transform: 'translateX(-110%)', opacity: 0 },
                { opacity: 0, offset: 0.2 },
                { opacity: 1, offset: 0.5 },
                { transform: 'translateX(110%)', opacity: 0 },
            ],
            { duration: DURATION * 0.8, easing: 'cubic-bezier(.45,0,.55,1)' },
        ),
    );
}

/** Kartu pelajar di beranda siswa: depan data siswa, ketuk untuk membalik ke visi dan misi. */
export function StudentCard({ card }: { card: Card }) {
    const [angle, setAngle] = useState(0);
    const spinRef = useRef<HTMLDivElement>(null);
    const shadowRef = useRef<HTMLDivElement>(null);
    const back = (angle / 180) % 2 === 1;

    function toggle() {
        const [spin, shadow] = [spinRef.current, shadowRef.current];

        if (
            spin &&
            shadow &&
            !window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            // Ketukan beruntun: selesaikan animasi berjalan dulu agar putaran tidak menumpuk.
            [spin, shadow].forEach((el) =>
                el
                    .getAnimations({ subtree: true })
                    .forEach((animation) => animation.finish()),
            );
            flip(spin, shadow, angle);
            navigator.vibrate?.(12);
        }

        setAngle((value) => value + 180);
    }

    return (
        <section aria-label="Kartu pelajar" className="@container relative">
            <div
                ref={shadowRef}
                aria-hidden="true"
                className="absolute inset-x-[8%] -bottom-[3%] h-[14%] rounded-[50%] bg-navy/35 opacity-55 blur-xl will-change-[transform,opacity]"
            />
            {/* Perspektif ikut lebar kartu (300cqw dari section) agar gerakan sama di HP dan laptop. */}
            <div className="@container relative aspect-[85.6/54] w-full [perspective:300cqw]">
                <div
                    ref={spinRef}
                    style={{ transform: `rotateY(${angle}deg)` }}
                    className="relative size-full will-change-transform [transform-style:preserve-3d]"
                >
                    <Front card={card} hidden={back} />
                    <Back card={card} hidden={!back} />
                </div>
                <button
                    type="button"
                    onClick={toggle}
                    aria-pressed={back}
                    aria-label={
                        back
                            ? 'Balik ke sisi depan kartu'
                            : 'Balik kartu untuk melihat visi dan misi'
                    }
                    className="absolute inset-0 z-10 cursor-pointer rounded-[3.2cqw] outline-none focus-visible:ring-4 focus-visible:ring-ring"
                />
            </div>
        </section>
    );
}
