/**
 * Ilustrasi sekolah bergaya vektor datar: gedung SMAN 6, siswa dan siswi berseragam
 * putih abu-abu, serta guru berbatik PGRI. Dekoratif (aria-hidden); dipakai di halaman masuk dan halaman lain,
 * kecuali beranda yang memakai kartu pelajar.
 */
import { useId } from 'react';

/** Siswa laki-laki, kotak 60 x 130, kaki di y = 128. */
function Boy() {
    return (
        <>
            {/* tas */}
            <path
                d="M4 50 Q4 42 12 42 L16 42 L16 84 L8 84 Q4 84 4 79 Z"
                fill="#33496B"
            />
            <rect x="5" y="62" width="9" height="12" rx="2" fill="#2A3D5B" />
            {/* kaki/celana */}
            <path
                d="M17 78 L43 78 L44 120 L34 120 L30.5 92 L27 120 L17 120 Z"
                fill="#9CA3AD"
            />
            <path d="M30.5 92 L34 120 L44 120 L43 80 Z" fill="#8A929C" />
            {/* sepatu */}
            <path
                d="M15 119 L28 119 Q30 124 28 126 L12 126 Q11 121 15 119 Z"
                fill="#2B2D31"
            />
            <rect
                x="11"
                y="125"
                width="18"
                height="2.5"
                rx="1.2"
                fill="#FFFFFF"
            />
            <path
                d="M33 119 L45 119 Q49 121 49 126 L33 126 Q31 123 33 119 Z"
                fill="#2B2D31"
            />
            <rect
                x="32"
                y="125"
                width="18"
                height="2.5"
                rx="1.2"
                fill="#FFFFFF"
            />
            <path
                d="M17 121 L23 121 M36 121 L42 121"
                stroke="#FFFFFF"
                strokeWidth="1"
            />
            {/* kemeja */}
            <path
                d="M18 41 Q30 37 42 41 Q46 42 47 47 L44 78 L17 78 L14 47 Q15 42 18 41 Z"
                fill="#F4F0E8"
            />
            <path d="M44 78 L45 56 Q42 66 40 78 Z" fill="#E6DFD2" />
            {/* lengan pendek */}
            <path d="M15 43 Q9 46 9 56 L17 58 L19 47 Z" fill="#F4F0E8" />
            <path d="M45 43 Q51 46 51 56 L43 58 L41 47 Z" fill="#F4F0E8" />
            <path
                d="M9 55 L17 57 M51 55 L43 57"
                stroke="#E4DDD0"
                strokeWidth="1"
            />
            {/* tali tas: dari genggaman naik ke bahu lalu melengkung ke belakang masuk ke tas */}
            <path
                d="M16.5 70 L16.5 50 Q16.5 45.2 12.6 44.4"
                stroke="#2A3D5B"
                strokeWidth="3"
                fill="none"
            />
            {/* lengan kiri menggenggam tali */}
            <path
                d="M10 56 L16 57 Q16 64 18 66 L14 69 Q9 63 10 56 Z"
                fill="#F3B48E"
            />
            <ellipse cx="17" cy="66" rx="3.2" ry="2.8" fill="#F6C09C" />
            {/* lengan kanan masuk saku */}
            <path
                d="M44 57 L50 56 Q51 66 45 76 L41 73 Q45 66 44 57 Z"
                fill="#F3B48E"
            />
            <path d="M30 40 L30 78" stroke="#E4DDD0" strokeWidth="1" />
            {/* dasi */}
            <path d="M28 41 L32 41 L31.2 44 L28.8 44 Z" fill="#7B838D" />
            <path d="M28.8 44 L31.2 44 L33 68 L30 72 L27 68 Z" fill="#8A929C" />
            {/* bendera merah putih di atas saku */}
            <rect x="35.8" y="45.2" width="5" height="1.6" fill="#E0463F" />
            <rect
                x="35.8"
                y="46.800000000000004"
                width="5"
                height="1.6"
                fill="#FFFFFF"
            />
            <rect
                x="35.8"
                y="45.2"
                width="5"
                height="3.2"
                fill="none"
                stroke="#D8D0C2"
                strokeWidth=".35"
            />
            {/* badge OSIS di saku */}
            <rect
                x="35.5"
                y="49"
                width="5.5"
                height="6"
                rx=".8"
                fill="#2F2F33"
            />
            <rect
                x="37.4"
                y="50.4"
                width="2.7"
                height="3"
                rx=".5"
                fill="#E5B52F"
            />
            {/* ikat pinggang */}
            <rect x="16" y="76" width="29" height="3.5" fill="#2F2F33" />
            <rect x="28.5" y="76" width="4" height="3.5" fill="#9AA3B2" />
            {/* leher & kepala */}
            <rect x="27" y="33" width="7" height="7" rx="2" fill="#E9A47F" />
            <ellipse cx="30.5" cy="22" rx="11.5" ry="12.5" fill="#F6C09C" />
            <ellipse cx="19.5" cy="23" rx="2.2" ry="3" fill="#F3B48E" />
            <path
                d="M20.2 21.4 Q18.6 22.6 19.6 24.6"
                stroke="#E39D79"
                strokeWidth=".6"
                fill="none"
                strokeLinecap="round"
            />
            {/* rambut jabrik rapi: jambul runcing di atas, poni runcing disisir ke kanan */}
            <path
                d="M18.6 23 C16.4 15.6 18.4 9 24 5.8 C25.6 4.4 27.6 3.4 29.6 3 C29 2 28.6 1.4 27.6 0.8 C31 0.6 33.4 1.4 34.6 2.8 C35.4 2 36.6 1.6 38.2 1.8 C37.6 2.4 37.4 3.2 37.6 4 C42.6 6 45.8 11 45 16.4 C44.8 18.2 43.8 19.6 42.2 20.6 C41.8 18.4 41 16.8 39.6 15.8 C39.4 17 38.6 17.8 37.4 18.2 C37.6 16.6 37 15 35.8 14 C34.2 15.4 32.2 16 30 15.6 C31 15 31.6 14.4 31.8 13.6 C28.2 14.4 24.4 16.4 21.8 19.6 C21.2 20.6 20.4 22.4 18.6 23 Z"
                fill="#5A3A2C"
            />
            <path
                d="M24.6 8.2 C28 5.6 33 4.8 37.6 6.2 M27.6 11 C31.4 9.2 36.6 9.4 41 12.2"
                stroke="#7A5442"
                strokeWidth=".7"
                fill="none"
                strokeLinecap="round"
            />
            <ellipse cx="29" cy="23" rx="1.3" ry="1.8" fill="#2B2B33" />
            <ellipse cx="36.5" cy="23" rx="1.3" ry="1.8" fill="#2B2B33" />
            <circle cx="29.5" cy="22.3" r=".45" fill="#FFFFFF" />
            <circle cx="37" cy="22.3" r=".45" fill="#FFFFFF" />
            <path
                d="M27 19.5 L31 19 M35 19 L38.5 19.5"
                stroke="#5A3A2C"
                strokeWidth="1"
                strokeLinecap="round"
            />
            <path
                d="M31.5 29 Q33.5 30.2 35.5 29"
                stroke="#C26F5A"
                strokeWidth="1"
                fill="none"
                strokeLinecap="round"
            />
        </>
    );
}

/** Siswi berjilbab, kotak 60 x 132, kaki di y = 130. */
function Girl() {
    return (
        <>
            {/* tas */}
            <path
                d="M44 50 Q44 42 51 42 L54 42 Q58 42 58 48 L58 80 Q58 84 54 84 L46 84 Z"
                fill="#33496B"
            />
            <rect x="47" y="60" width="9" height="12" rx="2" fill="#2A3D5B" />
            {/* rok */}
            <path d="M18 74 L44 74 L50 124 L12 124 Z" fill="#9CA3AD" />
            <path
                d="M24 80 L21 122 M38 80 L41 122"
                stroke="#878F99"
                strokeWidth="1"
            />
            {/* sepatu */}
            <path
                d="M16 123 L28 123 Q30 127 28 129 L13 129 Q12 125 16 123 Z"
                fill="#2B2D31"
            />
            <rect
                x="12"
                y="128"
                width="17"
                height="2.5"
                rx="1.2"
                fill="#FFFFFF"
            />
            <path
                d="M34 123 L45 123 Q49 125 49 129 L34 129 Q32 126 34 123 Z"
                fill="#2B2D31"
            />
            <rect
                x="33"
                y="128"
                width="17"
                height="2.5"
                rx="1.2"
                fill="#FFFFFF"
            />
            {/* kemeja lengan panjang */}
            <path d="M17 42 Q31 37 45 42 L46 76 L16 76 Z" fill="#F4F0E8" />
            <path d="M17 42 Q11 50 12 66 L18 66 L20 50 Z" fill="#F4F0E8" />
            <path d="M45 42 Q51 50 50 66 L44 66 L42 50 Z" fill="#F4F0E8" />
            {/* jilbab */}
            <path
                d="M17 24 C15.6 11 21.8 4 31 4 C40.2 4 46.4 11 45 24 C45.2 28.6 46.4 32.6 47.6 35.6 C48.6 38.2 47.4 40.6 44.6 41.8 C40.6 43.6 36 44.4 31 44.4 C26 44.4 21.4 43.6 17.4 41.8 C14.6 40.6 13.4 38.2 14.4 35.6 C15.6 32.6 16.8 28.6 17 24 Z"
                fill="#F1ECE3"
            />
            <path
                d="M19 32.6 Q24.6 39.4 31 39.4 Q37.4 39.4 43 32.6 C43.8 35.4 44.6 37.6 45.4 39.2 Q38.6 43.4 31 43.4 Q23.4 43.4 16.6 39.2 C17.4 37.6 18.2 35.4 19 32.6 Z"
                fill="#E6DFD2"
            />
            <path
                d="M24 6.4 C28 4.8 34 4.8 38 6.4"
                stroke="#FFFFFF"
                strokeWidth="1.1"
                fill="none"
                strokeLinecap="round"
            />
            {/* tali tas di bahu kanan: dari dada naik ke pundak lalu turun ke tas di punggung */}
            <path
                d="M45 64 L44.6 47 Q44.6 42.8 48.4 42.6 Q50.8 42.6 51.8 44.6"
                stroke="#2A3D5B"
                strokeWidth="2.6"
                fill="none"
            />
            {/* buku */}
            <rect
                x="17"
                y="49"
                width="18"
                height="15"
                rx="1.5"
                fill="#B75D4C"
                transform="rotate(-10 26 56)"
            />
            <rect
                x="19"
                y="46"
                width="17"
                height="4"
                rx="1"
                fill="#E6C98E"
                transform="rotate(-10 27 48)"
            />
            {/* tangan memeluk buku */}
            <path
                d="M12 64 Q20 66 30 61 L31 65 Q21 71 13 68 Z"
                fill="#F4F0E8"
            />
            <ellipse cx="31" cy="62.5" rx="3.2" ry="2.6" fill="#F3B48E" />
            <path
                d="M50 64 Q42 68 36 64 L35 60 Q43 63 49 60 Z"
                fill="#F4F0E8"
            />
            <ellipse cx="35" cy="61.5" rx="3" ry="2.5" fill="#F3B48E" />
            {/* bendera merah putih di atas saku */}
            <rect x="37.2" y="47.8" width="5" height="1.6" fill="#E0463F" />
            <rect x="37.2" y="49.4" width="5" height="1.6" fill="#FFFFFF" />
            <rect
                x="37.2"
                y="47.8"
                width="5"
                height="3.2"
                fill="none"
                stroke="#D8D0C2"
                strokeWidth=".35"
            />
            {/* badge OSIS di saku */}
            <rect
                x="37"
                y="51.6"
                width="5.5"
                height="6"
                rx=".8"
                fill="#2F2F33"
            />
            <rect
                x="38.4"
                y="53"
                width="2.7"
                height="3"
                rx=".5"
                fill="#E5B52F"
            />
            {/* wajah */}
            <ellipse cx="31" cy="22" rx="9.5" ry="11" fill="#F6C09C" />
            <path
                d="M21.5 18 Q22 8 31 8 Q40 8 40.5 18 Q36 12 31 12 Q26 12 21.5 18 Z"
                fill="#F1ECE3"
            />
            <path
                d="M21.6 17.6 Q26 12.2 31 12.2 Q36 12.2 40.4 17.6"
                stroke="#E6DFD2"
                strokeWidth=".6"
                fill="none"
            />
            <ellipse cx="27.5" cy="22.5" rx="1.3" ry="1.8" fill="#2B2B33" />
            <ellipse cx="34.5" cy="22.5" rx="1.3" ry="1.8" fill="#2B2B33" />
            <circle cx="28" cy="21.8" r=".45" fill="#FFFFFF" />
            <circle cx="35" cy="21.8" r=".45" fill="#FFFFFF" />
            <path
                d="M25.5 19.3 L29 19 M33 19 L36.5 19.3"
                stroke="#5A3A2C"
                strokeWidth="1"
                strokeLinecap="round"
            />
            <ellipse
                cx="25"
                cy="26.5"
                rx="2"
                ry="1.2"
                fill="#F2A08C"
                opacity=".6"
            />
            <ellipse
                cx="37"
                cy="26.5"
                rx="2"
                ry="1.2"
                fill="#F2A08C"
                opacity=".6"
            />
            <path
                d="M29 28.5 Q31 29.8 33 28.5"
                stroke="#C26F5A"
                strokeWidth="1"
                fill="none"
                strokeLinecap="round"
            />
        </>
    );
}

const INK = '#1F2228';

/**
 * Motif batik PGRI (putih dengan pita hitam berbentuk V dan sulur), dipotong mengikuti bentuk kemeja.
 * shift menggeser motif ke bawah untuk kemeja yang lebih rendah.
 */
function PgriBatik({ clip, shift = 0 }: { clip: string; shift?: number }) {
    return (
        <g clipPath={`url(#${clip})`}>
            <rect x="0" y="30" width="62" height="70" fill="#F7F7F4" />
            <g transform={`translate(0 ${shift})`}>
                {/* pita V besar di dada */}
                <path
                    d="M8 49 L31 72 L54 49 L54 58 L31 81 L8 58 Z"
                    fill={INK}
                />
                <g fill="#F7F7F4">
                    <circle cx="14" cy="56" r="1.3" />
                    <circle cx="19.5" cy="61.5" r="1.3" />
                    <circle cx="25" cy="67" r="1.3" />
                    <circle cx="37" cy="67" r="1.3" />
                    <circle cx="42.5" cy="61.5" r="1.3" />
                    <circle cx="48" cy="56" r="1.3" />
                    <path d="M29.6 75 L31 72.6 L32.4 75 L31 77.4 Z" />
                </g>
                {/* sulur di dada atas dan bawah pita */}
                <g
                    fill="none"
                    stroke={INK}
                    strokeWidth="1.1"
                    strokeLinecap="round"
                >
                    <path d="M17 45 q2 -2.4 4 0 t4 0" />
                    <path d="M37 45 q2 -2.4 4 0 t4 0" />
                    <circle cx="31" cy="50" r="1.6" />
                    <path d="M16 70 q1.5 3 4 2" />
                    <path d="M46 70 q-1.5 3 -4 2" />
                    <path d="M18 83 q2 -2.6 4 0 t4 0 t4 0 t4 0 t4 0" />
                </g>
                {/* pita lengan */}
                <rect x="6" y="63" width="7.5" height="2.6" fill={INK} />
                <rect x="48.5" y="63" width="7.5" height="2.6" fill={INK} />
                {/* sulur di sisi bawah */}
                <g
                    fill="none"
                    stroke={INK}
                    strokeWidth="1"
                    strokeLinecap="round"
                >
                    <path d="M15 76 q2 -2 3.5 0" />
                    <path d="M47 76 q-2 -2 -3.5 0" />
                </g>
            </g>
        </g>
    );
}

/** Guru laki-laki berbatik PGRI dan celana hitam, berkacamata dan berkumis. Kotak 60 x 130, kaki di y = 128. */
function TeacherMan() {
    const clip = `pgri-${useId().replace(/:/g, '')}`;

    return (
        <>
            <defs>
                <clipPath id={clip}>
                    <path d="M17 40 Q30 36 43 40 Q47 41 48 46 L45 82 L16 82 L13 46 Q14 41 17 40 Z" />
                    <path d="M15 43 Q9 47 9.5 70 L16 71 L19 47 Z" />
                    <path d="M45 43 Q51 47 50.5 70 L44 71 L41 47 Z" />
                </clipPath>
            </defs>
            {/* celana hitam */}
            <path
                d="M18 80 L43 80 L44 120 L34 120 L30.5 94 L27 120 L17 120 Z"
                fill="#22252B"
            />
            <path d="M30.5 94 L34 120 L44 120 L43 82 Z" fill="#1A1C21" />
            {/* sepatu pantofel */}
            <path
                d="M14 119 L28 119 Q30 123 28 126 L11 126 Q10 121 14 119 Z"
                fill="#111215"
            />
            <path
                d="M33 119 L46 119 Q50 121 50 126 L33 126 Q31 123 33 119 Z"
                fill="#111215"
            />
            {/* kemeja batik */}
            <PgriBatik clip={clip} />
            <path d="M30 41 L30 82" stroke="#C9CCD3" strokeWidth=".8" />
            <path
                d="M45 82 L46.5 56 Q43 70 41 82 Z"
                fill="#000"
                opacity=".08"
            />
            {/* tangan */}
            <ellipse cx="12.8" cy="72.5" rx="3.2" ry="3" fill="#E9AA84" />
            <ellipse cx="47.2" cy="72.5" rx="3.2" ry="3" fill="#E9AA84" />
            {/* kerah */}
            <path
                d="M23 38 L30 43 L26 47 Z M37 38 L30 43 L34 47 Z"
                fill="#FFFFFF"
                stroke={INK}
                strokeWidth=".7"
                strokeLinejoin="round"
            />
            {/* leher lebar dan pendek, kepala diturunkan agar proporsional */}
            <path
                d="M25.3 32 L35.7 32 L36.3 39.5 Q30.5 42.5 24.7 39.5 Z"
                fill="#DB9B76"
            />
            <g transform="translate(0 3)">
                <ellipse
                    cx="30.5"
                    cy="20.5"
                    rx="10.5"
                    ry="11.5"
                    fill="#EDB48F"
                />
                <ellipse cx="20.3" cy="21.5" rx="2" ry="2.8" fill="#E5A57F" />
                <ellipse cx="40.7" cy="21.5" rx="2" ry="2.8" fill="#E5A57F" />
                {/* rambut pendek rapi */}
                <path
                    d="M19.5 20 Q18 9 25 6 Q31 3.5 37 6 Q43 9 41.5 20 Q40.5 13.5 36 12 Q30 13.5 25.5 11.5 Q21.5 13.5 19.5 20 Z"
                    fill="#2A2522"
                />
                <path
                    d="M25.5 11.5 Q29 8 34 8.5"
                    stroke="#4A4440"
                    strokeWidth="1.2"
                    fill="none"
                    strokeLinecap="round"
                />
                {/* kacamata */}
                <rect
                    x="23.3"
                    y="18.6"
                    width="6.6"
                    height="5.2"
                    rx="2"
                    fill="#FFFFFF"
                    fillOpacity=".25"
                    stroke="#2B2B33"
                    strokeWidth="1"
                />
                <rect
                    x="31.6"
                    y="18.6"
                    width="6.6"
                    height="5.2"
                    rx="2"
                    fill="#FFFFFF"
                    fillOpacity=".25"
                    stroke="#2B2B33"
                    strokeWidth="1"
                />
                <path
                    d="M29.9 20.6 L31.6 20.6"
                    stroke="#2B2B33"
                    strokeWidth="1"
                />
                <ellipse cx="26.6" cy="21.3" rx="1.1" ry="1.4" fill="#2B2B33" />
                <ellipse cx="34.9" cy="21.3" rx="1.1" ry="1.4" fill="#2B2B33" />
                <path
                    d="M24 17 L28.5 16.5 M32.5 16.5 L37 17"
                    stroke="#2A2522"
                    strokeWidth="1.1"
                    strokeLinecap="round"
                />
                {/* kumis tipis dan senyum */}
                <path
                    d="M27.3 26.6 Q30.7 25.2 34.1 26.6 Q30.7 27.5 27.3 26.6 Z"
                    fill="#2A2522"
                />
                <path
                    d="M28.3 28.8 Q30.7 30 33.1 28.8"
                    stroke="#B9654F"
                    strokeWidth="1"
                    fill="none"
                    strokeLinecap="round"
                />
            </g>
        </>
    );
}

/** Guru perempuan berjilbab hitam, berbatik PGRI dan celana hitam. Kotak 60 x 132, kaki di y = 130. */
function TeacherWoman() {
    const clip = `pgri-${useId().replace(/:/g, '')}`;

    return (
        <>
            <defs>
                <clipPath id={clip}>
                    <path d="M16 46 Q31 41 46 46 L48 88 L14 88 Z" />
                    <path d="M16 46 Q10 54 10.5 74 L16.5 74 L19 54 Z" />
                    <path d="M46 46 Q52 54 51.5 74 L45.5 74 L43 54 Z" />
                </clipPath>
            </defs>
            {/* celana hitam */}
            <path
                d="M17 86 L45 86 L45.5 124 L33 124 L31 98 L29 124 L16.5 124 Z"
                fill="#22252B"
            />
            <path d="M31 98 L33 124 L45.5 124 L45 88 Z" fill="#1A1C21" />
            {/* sepatu */}
            <path
                d="M15 123 L28 123 Q30 126.5 28 129.5 L12.5 129.5 Q11.5 125.5 15 123 Z"
                fill="#111215"
            />
            <path
                d="M34 123 L46 123 Q50 125.5 50 129.5 L34 129.5 Q32 126.5 34 123 Z"
                fill="#111215"
            />
            {/* kemeja batik */}
            <PgriBatik clip={clip} shift={4} />
            <path
                d="M48 88 L46.5 62 Q44 76 42 88 Z"
                fill="#000"
                opacity=".08"
            />
            {/* tangan */}
            <ellipse cx="13.5" cy="76" rx="3" ry="2.8" fill="#EDB48F" />
            <ellipse cx="48.5" cy="76" rx="3" ry="2.8" fill="#EDB48F" />
            {/* jilbab hitam menutup leher, berakhir di dada; kepala diturunkan agar leher tidak panjang */}
            <g transform="translate(0 4)">
                <path
                    d="M18 26 Q16 5 31 5 Q46 5 44 26 L45 35 Q38 43.5 31 43.5 Q24 43.5 17 35 Z"
                    fill="#23262D"
                />
                <path
                    d="M20.5 30 Q25 37 31 37 Q37 37 41.5 30"
                    stroke="#353943"
                    strokeWidth="1.2"
                    fill="none"
                    strokeLinecap="round"
                />
                {/* wajah */}
                <ellipse cx="31" cy="22" rx="9" ry="10.5" fill="#EDB48F" />
                <path
                    d="M22 18 Q22 9 31 9 Q40 9 40 18 Q36 12.5 31 12.5 Q26 12.5 22 18 Z"
                    fill="#23262D"
                />
                {/* mata tersenyum, alis, pipi, bibir merah */}
                <path
                    d="M25.8 22.6 Q27.6 20.8 29.4 22.6"
                    stroke="#2B2B33"
                    strokeWidth="1.3"
                    fill="none"
                    strokeLinecap="round"
                />
                <path
                    d="M32.6 22.6 Q34.4 20.8 36.2 22.6"
                    stroke="#2B2B33"
                    strokeWidth="1.3"
                    fill="none"
                    strokeLinecap="round"
                />
                <path
                    d="M25.3 18.6 L29 18.1 M33 18.1 L36.7 18.6"
                    stroke="#4A3328"
                    strokeWidth="1"
                    strokeLinecap="round"
                />
                <ellipse
                    cx="25.2"
                    cy="26"
                    rx="2"
                    ry="1.2"
                    fill="#E8907A"
                    opacity=".55"
                />
                <ellipse
                    cx="36.8"
                    cy="26"
                    rx="2"
                    ry="1.2"
                    fill="#E8907A"
                    opacity=".55"
                />
                <path
                    d="M28.5 27.6 Q31 30 33.5 27.6 Q31 28.6 28.5 27.6 Z"
                    fill="#D9534F"
                />
            </g>
        </>
    );
}

function Building() {
    return (
        <>
            {/* tiang bendera */}
            <rect
                x="256"
                y="40"
                width="2.5"
                height="142"
                rx="1"
                fill="#8A9AB5"
            />
            <rect x="258.5" y="42" width="22" height="7" fill="#D93B3B" />
            <rect
                x="258.5"
                y="49"
                width="22"
                height="7"
                fill="#FFFFFF"
                stroke="#E3EAF7"
                strokeWidth=".8"
            />
            <circle cx="257.25" cy="39" r="2.5" fill="#F6E00C" />
            {/* gedung */}
            <g>
                <rect x="58" y="76" width="204" height="106" fill="#F1ECE3" />
                <rect x="58" y="128" width="204" height="4" fill="#F6E00C" />
                <path d="M50 78 L84 52 L236 52 L270 78 Z" fill="#1558D4" />
                <rect
                    x="48"
                    y="76"
                    width="224"
                    height="6"
                    rx="2"
                    fill="#F6E00C"
                />
                {/* bagian tengah */}
                <rect x="128" y="58" width="64" height="124" fill="#FAF7F1" />
                <path d="M120 62 L160 34 L200 62 Z" fill="#0A1D6C" />
                <rect
                    x="118"
                    y="60"
                    width="84"
                    height="5"
                    rx="2"
                    fill="#F6E00C"
                />
                <rect
                    x="138"
                    y="70"
                    width="44"
                    height="10"
                    rx="2"
                    fill="#0A1D6C"
                />
                <text
                    x="160"
                    y="77.5"
                    fontFamily="Plus Jakarta Sans, sans-serif"
                    fontSize="5"
                    fontWeight="800"
                    fill="#F6E00C"
                    textAnchor="middle"
                >
                    SMAN 6 LUTRA
                </text>
                {/* pintu */}
                <rect
                    x="143"
                    y="137"
                    width="34"
                    height="45"
                    rx="3"
                    fill="#F6E00C"
                />
                <rect
                    x="146"
                    y="140"
                    width="28"
                    height="42"
                    rx="2"
                    fill="#1558D4"
                />
                <rect x="159.5" y="140" width="1" height="42" fill="#0A1D6C" />
                <rect x="140" y="178" width="40" height="4" fill="#D8D0C0" />
                {/* jendela lantai 2 */}
                <g fill="#BFD3F2" stroke="#FFFFFF" strokeWidth="2">
                    <rect x="70" y="92" width="20" height="24" rx="2" />
                    <rect x="98" y="92" width="20" height="24" rx="2" />
                    <rect x="140" y="92" width="16" height="24" rx="2" />
                    <rect x="164" y="92" width="16" height="24" rx="2" />
                    <rect x="202" y="92" width="20" height="24" rx="2" />
                    <rect x="230" y="92" width="20" height="24" rx="2" />
                    <rect x="70" y="142" width="20" height="24" rx="2" />
                    <rect x="98" y="142" width="20" height="24" rx="2" />
                    <rect x="202" y="142" width="20" height="24" rx="2" />
                    <rect x="230" y="142" width="20" height="24" rx="2" />
                </g>
                <g fill="#FFFFFF" opacity=".55">
                    <path d="M72 94 L80 94 L72 104 Z" />
                    <path d="M100 94 L108 94 L100 104 Z" />
                    <path d="M204 94 L212 94 L204 104 Z" />
                    <path d="M232 94 L240 94 L232 104 Z" />
                    <path d="M72 144 L80 144 L72 154 Z" />
                    <path d="M100 144 L108 144 L100 154 Z" />
                    <path d="M204 144 L212 144 L204 154 Z" />
                    <path d="M232 144 L240 144 L232 154 Z" />
                </g>
            </g>
            {/* siswa */}
        </>
    );
}

export function SchoolScene({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 320 200" className={className} aria-hidden="true">
            {/* tanah */}
            <ellipse cx="160" cy="186" rx="150" ry="10" fill="#E3EAF7" />
            {/* pohon */}
            <g>
                <rect
                    x="22"
                    y="128"
                    width="5"
                    height="54"
                    rx="2"
                    fill="#7A5A44"
                />
                <circle cx="24" cy="118" r="20" fill="#6F9E78" />
                <circle cx="14" cy="128" r="13" fill="#5F8E69" />
                <circle cx="35" cy="126" r="12" fill="#7FAE87" />
                <rect
                    x="293"
                    y="132"
                    width="5"
                    height="50"
                    rx="2"
                    fill="#7A5A44"
                />
                <circle cx="295" cy="122" r="18" fill="#6F9E78" />
                <circle cx="305" cy="132" r="12" fill="#5F8E69" />
                <circle cx="285" cy="131" r="11" fill="#7FAE87" />
            </g>
            <Building />
            <ellipse cx="102" cy="187" rx="24" ry="3.5" fill="#C9D5EA" />
            <g transform="translate(72 60)">
                <Boy />
            </g>
            <ellipse cx="227" cy="189" rx="24" ry="3.5" fill="#C9D5EA" />
            <g transform="translate(196 58)">
                <Girl />
            </g>
        </svg>
    );
}

/** Siswa dan siswi berdampingan tanpa gedung, untuk keadaan kosong dan dialog. */
export function StudentsIllustration({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 130 140" className={className} aria-hidden="true">
            <ellipse cx="65" cy="134" rx="56" ry="4" fill="#E3EAF7" />
            <g transform="translate(4 4)">
                <Boy />
            </g>
            <g transform="translate(66 2)">
                <Girl />
            </g>
        </svg>
    );
}

/** Satu tokoh: siswa untuk 'L', siswi untuk 'P' (FR-UI-01). */
export function StudentFigure({
    gender,
    className,
}: {
    gender: 'L' | 'P';
    className?: string;
}) {
    return (
        <svg viewBox="0 0 64 140" className={className} aria-hidden="true">
            <ellipse cx="32" cy="134" rx="26" ry="4" fill="#E3EAF7" />
            <g transform={gender === 'L' ? 'translate(2 4)' : 'translate(1 2)'}>
                {gender === 'L' ? <Boy /> : <Girl />}
            </g>
        </svg>
    );
}

/** Dua guru (laki-laki dan perempuan) untuk pengguna dewasa tanpa jenis kelamin tercatat. */
export function TeachersIllustration({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 130 140" className={className} aria-hidden="true">
            <ellipse cx="65" cy="134" rx="56" ry="4" fill="#E3EAF7" />
            <g transform="translate(4 4)">
                <TeacherMan />
            </g>
            <g transform="translate(66 2)">
                <TeacherWoman />
            </g>
        </svg>
    );
}

/** Satu tokoh guru: laki-laki untuk 'L', perempuan untuk 'P'. Gaya sama dengan tokoh siswa, wajah berbeda. */
export function TeacherFigure({
    gender,
    className,
}: {
    gender: 'L' | 'P';
    className?: string;
}) {
    return (
        <svg viewBox="0 0 64 140" className={className} aria-hidden="true">
            <ellipse cx="32" cy="134" rx="26" ry="4" fill="#E3EAF7" />
            <g transform={gender === 'L' ? 'translate(2 4)' : 'translate(1 2)'}>
                {gender === 'L' ? <TeacherMan /> : <TeacherWoman />}
            </g>
        </svg>
    );
}
