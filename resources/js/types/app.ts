/** Data yang dikirim AppPageController ke halaman pengguna. */

export type AttendanceStatus =
    | 'hadir'
    | 'terlambat'
    | 'cepat_pulang'
    | 'izin'
    | 'sakit'
    | 'dinas_luar'
    | 'alpa';

export type IdentityCard = {
    name: string;
    identifier: string;
    kind: 'siswa' | 'guru' | 'pegawai';
    class: string | null;
    gender: 'L' | 'P' | null;
    academic_year: string | null;
};

/** Tempat, tanggal, dan kepala sekolah di kartu pelajar beserta gambar tanda tangan dan stempelnya. */
export type SignatureBlock = {
    place: string;
    date: string | null;
    principal: string | null;
    principal_nip: string | null;
    signature: string | null;
    stamp: string | null;
};

export type StudentCard = {
    nis: string | null;
    nisn: string;
    name: string;
    photo: string | null;
    gender: 'L' | 'P';
    birth: string | null;
    religion: string | null;
    address: string | null;
    school: SignatureBlock & {
        agency: string;
        title: string;
        address: string;
        vision: string | null;
        missions: string[];
    };
};

export type Today = {
    date: string;
    now: string;
    schoolDay: {
        check_in: string;
        check_in_until: string;
        check_out: string;
    } | null;
    masuk: string | null;
    pulang: string | null;
    status: AttendanceStatus | null;
    lateMinutes: number | null;
    earlyLeave: boolean;
};

export type WindowState = 'belum' | 'dibuka' | 'lewat';

export type PrayerType = 'dzuhur' | 'jumat' | 'ashar';

export type PrayerToday = {
    type: PrayerType;
    label: string;
    starts_at: string;
    ends_at: string;
    state: WindowState;
    status: 'hadir' | 'berhalangan' | 'tidak_sholat' | null;
    recorded_at: string | null;
};

export type SessionInfo = {
    id: number;
    activity: string;
    date: string;
    starts_at: string;
    ends_at: string;
    state: WindowState;
    status: 'hadir' | 'izin' | 'sakit' | 'alpa' | null;
};

export type Area = {
    geojson: { type: 'Polygon'; coordinates: [number, number][][] };
    expansion_m: number;
    accuracy_limit_m: number;
};
