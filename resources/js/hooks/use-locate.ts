import { useState } from 'react';

/** Ambil posisi perangkat satu kali untuk tombol "Lokasi saya" di peta area. */
export function useLocate(onFound: (coords: GeolocationCoordinates) => void) {
    const [locating, setLocating] = useState(false);
    const [locateError, setLocateError] = useState<string | null>(null);

    const locate = () => {
        setLocating(true);
        setLocateError(null);
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                onFound(coords);
                setLocating(false);
            },
            (error) => {
                setLocateError(
                    error.code === error.PERMISSION_DENIED
                        ? 'Izin lokasi ditolak. Aktifkan lokasi untuk situs ini di pengaturan browser.'
                        : 'Lokasi belum didapat. Coba lagi di tempat terbuka.',
                );
                setLocating(false);
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    };

    return { locate, locating, locateError };
}
