import { ApprovalList, ApprovalTabs } from '@/components/user/approval-list';
import type {
    ApprovalRequest,
    ApprovalStatus,
} from '@/components/user/approval-list';
import UserLayout from '@/layouts/user-layout';
import { index } from '@/routes/panel/approvals';

/** Persetujuan pengajuan guru, pegawai, dan siswa tanpa wali kelas (PA-15, FR-REQ-03). */
export default function Approvals({
    status,
    requests,
}: {
    status: ApprovalStatus;
    requests: ApprovalRequest[];
}) {
    return (
        <UserLayout title="Persetujuan pengajuan" panel>
            <p className="-mt-2 text-sm font-medium text-muted-foreground">
                Izin, sakit, dinas luar, dan cepat pulang dari guru, tenaga
                kependidikan, dan siswa yang kelasnya belum punya wali kelas.
            </p>
            <ApprovalTabs
                status={status}
                href={(value) =>
                    index.url({
                        query: value === 'menunggu' ? {} : { status: value },
                    })
                }
            />
            <ApprovalList
                status={status}
                requests={requests}
                attachmentLabel="Lampiran"
            />
        </UserLayout>
    );
}
