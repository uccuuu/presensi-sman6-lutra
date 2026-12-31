import { router } from '@inertiajs/react';
import { toast } from 'sonner';

// Tanpa pencatat ini, kiriman yang gagal (sinyal putus, server sibuk) tidak memberi kabar apa pun ke pengguna.
const MESSAGES: Record<number, string> = {
    403: 'Anda tidak punya akses untuk membuka atau mengubah ini.',
    404: 'Data tidak ditemukan. Mungkin sudah dihapus.',
    409: 'Data ini sudah diproses. Muat ulang halaman untuk melihat hasilnya.',
    413: 'Berkas terlalu besar.',
    429: 'Terlalu banyak percobaan. Tunggu satu menit, lalu coba lagi.',
    503: 'Aplikasi sedang diperbarui. Coba beberapa menit lagi.',
};

// Berkas halaman yang dicari sudah diganti pembaruan aplikasi: muat ulang agar memakai versi baru.
window.addEventListener('vite:preloadError', () => window.location.reload());

router.on('networkError', () => {
    toast.error('Tidak ada koneksi. Periksa internet Anda, lalu coba lagi.', {
        id: 'koneksi',
    });

    return false;
});

router.on('httpException', (event) => {
    const { status } = event.detail.response;

    if (status === 419) {
        // Halaman terlalu lama terbuka: ambil token baru tanpa menghapus isian atau foto yang sudah siap.
        router.reload({
            onSuccess: () =>
                toast.error('Sesi diperbarui. Silakan kirim sekali lagi.'),
        });

        return false;
    }

    if (import.meta.env.DEV && status >= 500) {
        return; // tampilkan rincian galat Laravel saat pengembangan
    }

    toast.error(
        MESSAGES[status] ?? 'Server bermasalah. Coba beberapa saat lagi.',
        { id: 'galat' },
    );

    return false;
});
