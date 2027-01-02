import type { IconName } from '@/components/icon';
import { dashboard } from '@/routes';
import { index as students } from '@/routes/panel/students';
import { index as settings } from '@/routes/panel/settings';
import { index as reports } from '@/routes/panel/reports';
import { index as approvals } from '@/routes/panel/approvals';
import { index as journals } from '@/routes/panel/journals';
import { index as activities } from '@/routes/panel/activities';
import { index as myActivities } from '@/routes/panel/my-activities';
import { draw as areaDraw, index as area } from '@/routes/panel/area';
import { index as calendar } from '@/routes/panel/calendar';
import { index as activityLog } from '@/routes/panel/activity-log';
import { index as announcementsPanel } from '@/routes/panel/announcements';
import { index as staffIndex } from '@/routes/panel/staff';
import { index as schedulesIndex } from '@/routes/panel/schedules';
import { index as adminsIndex } from '@/routes/panel/admins';

/** short: label ringkas untuk rel ikon tablet dan navigasi bawah ponsel. */
export type NavItem = {
    label: string;
    short?: string;
    href: string;
    icon: IconName;
};

type Role = 'super_admin' | 'admin' | 'kepala_sekolah' | 'pembina';

/**
 * Menu panel manajemen per peran (PA-01 sampai PA-18). Urutan mengikuti urutan isi data awal dari dasar:
 * pengaturan, kalender, tahun ajaran dan kelas (di Data siswa dan kelas), guru, jadwal, lalu menu harian.
 * bar: tampil di navigasi bawah ponsel lebih dulu, karena halaman persiapan jarang dibuka setelah terisi.
 * Hanya halaman yang sudah ada yang dicantumkan, agar tidak ada tautan ke halaman kosong.
 */
const MENU: { item: () => NavItem; roles: Role[]; bar?: true }[] = [
    {
        bar: true,
        item: () => ({
            label: 'Dasbor',
            href: dashboard.url(),
            icon: 'dashboard',
        }),
        roles: ['super_admin', 'admin', 'kepala_sekolah'],
    },
    {
        item: () => ({
            label: 'Pengaturan',
            href: settings.url(),
            icon: 'settings',
        }),
        roles: ['admin'],
    },
    {
        item: () => ({
            label: 'Kalender',
            href: calendar.url(),
            icon: 'event',
        }),
        roles: ['admin'],
    },
    {
        bar: true,
        item: () => ({
            label: 'Data siswa dan kelas',
            short: 'Siswa',
            href: students.url(),
            icon: 'school',
        }),
        roles: ['admin', 'super_admin'],
    },
    {
        bar: true,
        item: () => ({
            label: 'Data guru dan tenaga kependidikan',
            short: 'GTK',
            href: staffIndex.url(),
            icon: 'badge',
        }),
        roles: ['admin', 'super_admin'],
    },
    {
        bar: true,
        item: () => ({
            label: 'Jadwal pelajaran',
            short: 'Jadwal',
            href: schedulesIndex.url(),
            icon: 'calendar_month',
        }),
        roles: ['admin'],
    },
    {
        item: () => ({
            label: 'Kelas kegiatan',
            short: 'Kegiatan',
            href: activities.url(),
            icon: 'groups',
        }),
        roles: ['admin'],
    },
    {
        item: () => ({
            label: 'Kegiatan saya',
            short: 'Kegiatan',
            href: myActivities.url(),
            icon: 'groups',
        }),
        roles: ['pembina'],
    },
    {
        item: () => ({
            label: 'Persetujuan',
            href: approvals.url(),
            icon: 'fact_check',
        }),
        roles: ['admin'],
    },
    {
        item: () => ({
            label: 'Laporan',
            href: reports.url(),
            icon: 'bar_chart',
        }),
        roles: ['admin', 'kepala_sekolah'],
    },
    {
        item: () => ({
            label: 'Jurnal mengajar',
            short: 'Jurnal',
            href: journals.url(),
            icon: 'menu_book',
        }),
        roles: ['admin', 'kepala_sekolah'],
    },
    {
        item: () => ({
            label: 'Akun pimpinan',
            short: 'Pimpinan',
            href: adminsIndex.url(),
            icon: 'manage_accounts',
        }),
        roles: ['super_admin', 'admin', 'kepala_sekolah'],
    },
    {
        item: () => ({
            label: 'Area absensi',
            short: 'Area',
            href: area.url(),
            icon: 'map',
        }),
        roles: ['kepala_sekolah'],
    },
    {
        item: () => ({
            label: 'Area absensi',
            short: 'Area',
            href: areaDraw.url(),
            icon: 'map',
        }),
        roles: ['super_admin'],
    },
    {
        item: () => ({
            label: 'Pengumuman',
            href: announcementsPanel.url(),
            icon: 'campaign',
        }),
        roles: ['admin', 'kepala_sekolah', 'pembina'],
    },
    {
        item: () => ({
            label: 'Riwayat aktivitas',
            short: 'Riwayat',
            href: activityLog.url(),
            icon: 'manage_history',
        }),
        roles: ['admin', 'super_admin'],
    },
];

const ROLE_LABELS: [Role, string][] = [
    ['super_admin', 'Panel Super Admin'],
    ['admin', 'Panel Admin'],
    ['kepala_sekolah', 'Kepala Sekolah'],
    ['pembina', 'Pembina kegiatan'],
];

/** Menu panel untuk peran ini; kosong bila tidak punya panel. Butir pertama menjadi halaman utama panelnya. */
export function panelMenu(roles: string[]): NavItem[] {
    return allowed(roles).map(({ item }) => item());
}

/** Empat menu navigasi bawah ponsel: menu harian (bar) dulu, sisanya menurut urutan menu. */
export function panelBarMenu(roles: string[]): NavItem[] {
    const menu = allowed(roles);

    return [
        ...menu.filter((entry) => entry.bar),
        ...menu.filter((entry) => !entry.bar),
    ]
        .slice(0, 4)
        .map(({ item }) => item());
}

function allowed(roles: string[]) {
    return MENU.filter(({ roles: allowed }) =>
        allowed.some((role) => roles.includes(role)),
    );
}

/** Peran tertinggi pengguna, untuk keterangan di bawah nama sekolah. */
export function panelRoleLabel(roles: string[]): string {
    return ROLE_LABELS.find(([role]) => roles.includes(role))?.[1] ?? 'Panel';
}

export const ATTENDING_ROLES = ['guru', 'wali_kelas', 'pegawai', 'siswa'];
