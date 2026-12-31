import {
    ApprovalList,
    ApprovalTabs,
    LinkTabs,
} from '@/components/user/approval-list';
import type {
    ApprovalRequest,
    ApprovalStatus,
} from '@/components/user/approval-list';
import type { TeacherOption } from '@/components/user/substitute-fields';
import UserLayout from '@/layouts/user-layout';
import { index } from '@/routes/panel/approvals';

type Group = 'admin' | 'siswa';

/** Persetujuan pengajuan guru, pegawai, dan siswa tanpa wali kelas; juga izin siswa bila wali kelas berhalangan (PA-15, FR-REQ-03). */
export default function Approvals({
    status,
    group,
    pending,
    requests,
    teachers,
}: {
    status: ApprovalStatus;
    group: Group;
    pending: Record<Group, number>;
    requests: ApprovalRequest[];
    teachers: TeacherOption[];
}) {
    const url = (nextGroup: Group, nextStatus: ApprovalStatus) =>
        index.url({
            query: {
                ...(nextGroup === 'siswa' && { kelompok: nextGroup }),
                ...(nextStatus !== 'menunggu' && { status: nextStatus }),
            },
        });

    return (
        <UserLayout title="Persetujuan pengajuan" panel>
            <LinkTabs
                label="Kelompok pengajuan"
                value={group}
                tabs={[
                    ['admin', 'Guru dan tendik', pending.admin],
                    ['siswa', 'Izin siswa', pending.siswa],
                ]}
                href={(value) => url(value, 'menunggu')}
            />
            <p className="text-sm font-medium text-muted-foreground">
                {group === 'siswa'
                    ? 'Izin siswa disetujui wali kelasnya. Putuskan di sini hanya bila wali kelas berhalangan; keputusan pertama yang berlaku.'
                    : 'Izin, sakit, dinas luar, dan cepat pulang dari guru, tenaga kependidikan, dan siswa yang kelasnya belum punya wali kelas.'}
            </p>
            <ApprovalTabs status={status} href={(value) => url(group, value)} />
            <ApprovalList
                status={status}
                requests={requests}
                teachers={teachers}
                attachmentLabel={
                    group === 'siswa' ? 'Surat orang tua' : 'Lampiran'
                }
            />
        </UserLayout>
    );
}
