import type { IconName } from '@/components/icon';
import { dashboard } from '@/routes';

export type NavItem = { label: string; href: string; icon: IconName };

type Role = 'super_admin' | 'admin' | 'kepala_sekolah' | 'pembina';

/**
 * Menu panel manajemen per peran (PA-01 sampai PA-18). Urutan mengikuti Stitch.
 * Hanya halaman yang sudah ada yang dicantumkan, agar tidak ada tautan ke halaman kosong.
 */
const MENU: { item: () => NavItem; roles: Role[] }[] = [
    {
        item: () => ({
            label: 'Dasbor',
            href: dashboard.url(),
            icon: 'dashboard',
        }),
        roles: ['super_admin', 'admin', 'kepala_sekolah'],
    },
];

const ROLE_LABELS: [Role, string][] = [
    ['super_admin', 'Panel Super Admin'],
    ['admin', 'Panel Admin'],
    ['kepala_sekolah', 'Kepala Sekolah'],
    ['pembina', 'Pembina kegiatan'],
];

export function panelMenu(roles: string[]): NavItem[] {
    return MENU.filter(({ roles: allowed }) =>
        allowed.some((role) => roles.includes(role)),
    ).map(({ item }) => item());
}

/** Peran tertinggi pengguna, untuk keterangan di bawah nama sekolah. */
export function panelRoleLabel(roles: string[]): string {
    return ROLE_LABELS.find(([role]) => roles.includes(role))?.[1] ?? 'Panel';
}

export const ATTENDING_ROLES = ['guru', 'wali_kelas', 'pegawai', 'siswa'];
