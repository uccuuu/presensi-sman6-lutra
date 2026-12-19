import { StudentsIllustration } from '@/components/school-illustration';
import UserLayout from '@/layouts/user-layout';
import { beranda } from '@/routes';

/** Ponsel bergaya vektor datar dengan satu penanda langkah (titik menu atau tombol bagikan). */
function Phone({ marker }: { marker: 'menu' | 'share' }) {
    return (
        <svg
            viewBox="0 0 80 130"
            className="h-28 w-auto shrink-0"
            aria-hidden="true"
        >
            <rect x="4" y="2" width="72" height="126" rx="12" fill="#0A1D6C" />
            <rect x="9" y="12" width="62" height="106" rx="4" fill="#F4F7FD" />
            <rect x="30" y="6" width="20" height="3" rx="1.5" fill="#24395A" />
            <rect x="15" y="20" width="50" height="8" rx="2" fill="#1558D4" />
            <rect x="15" y="34" width="34" height="5" rx="2" fill="#BFD3F2" />
            <rect x="15" y="44" width="44" height="5" rx="2" fill="#E3EAF7" />
            <rect x="15" y="60" width="22" height="22" rx="4" fill="#F6E00C" />
            <rect x="42" y="60" width="22" height="22" rx="4" fill="#E8F0FC" />
            {marker === 'menu' ? (
                <g fill="#FFFFFF">
                    <circle cx="61" cy="21.5" r="1" />
                    <circle cx="61" cy="24" r="1" />
                    <circle cx="61" cy="26.5" r="1" />
                </g>
            ) : (
                <g>
                    <rect
                        x="15"
                        y="104"
                        width="50"
                        height="10"
                        rx="3"
                        fill="#E3EAF7"
                    />
                    <path
                        d="M40 112 V105 M37 107.5 L40 104.5 L43 107.5"
                        stroke="#1558D4"
                        strokeWidth="1.6"
                        fill="none"
                        strokeLinecap="round"
                    />
                </g>
            )}
        </svg>
    );
}

const SECTIONS = [
    {
        title: 'Pasang di layar utama Android',
        art: <Phone marker="menu" />,
        steps: [
            'Buka situs presensi di Google Chrome.',
            'Ketuk titik tiga di pojok kanan atas.',
            'Pilih Tambahkan ke layar utama, lalu Pasang.',
        ],
    },
    {
        title: 'Pasang di layar utama iPhone',
        art: <Phone marker="share" />,
        steps: [
            'Buka situs presensi di Safari.',
            'Ketuk tombol Bagikan di bilah bawah.',
            'Pilih Tambah ke Layar Utama.',
        ],
    },
    {
        title: 'Cara absen',
        art: <StudentsIllustration className="h-28 w-auto shrink-0" />,
        steps: [
            'Pastikan Anda berada di dalam area sekolah dan GPS ponsel aktif.',
            'Ketuk tombol Absen, pilih jenis presensi, lalu tunggu titik Anda masuk ke area di peta.',
            'Ambil swafoto dengan wajah di dalam garis bantu, lalu kirim.',
            'Tidak bisa hadir? Buat pengajuan izin atau sakit beserta surat orang tua.',
        ],
    },
];

/** Panduan memasang aplikasi dan cara absen (PU-16). */
export default function Guide() {
    return (
        <UserLayout title="Panduan" back={beranda.url()}>
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-3 lg:items-start">
                {SECTIONS.map((section) => (
                    <section
                        key={section.title}
                        className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                    >
                        <div className="flex justify-center rounded-md bg-accent py-3">
                            {section.art}
                        </div>
                        <h2 className="text-headline-sm">{section.title}</h2>
                        <ol className="flex list-decimal flex-col gap-1 pl-5 text-base">
                            {section.steps.map((step) => (
                                <li key={step}>{step}</li>
                            ))}
                        </ol>
                    </section>
                ))}
            </div>
        </UserLayout>
    );
}
