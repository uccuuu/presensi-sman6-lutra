import { ApprovalList, ApprovalTabs } from '@/components/user/approval-list';
import type {
    ApprovalRequest,
    ApprovalStatus,
} from '@/components/user/approval-list';
import UserLayout from '@/layouts/user-layout';
import { homeroom } from '@/routes';
import { approvals } from '@/routes/homeroom';

/** Persetujuan pengajuan siswa perwalian (PU-17, FR-REQ-03, FR-REQ-04). */
export default function Approvals({
    status,
    requests,
}: {
    status: ApprovalStatus;
    requests: ApprovalRequest[];
}) {
    return (
        <UserLayout title="Persetujuan pengajuan" back={homeroom.url()}>
            <ApprovalTabs
                status={status}
                href={(value) =>
                    approvals.url({
                        query: value === 'menunggu' ? {} : { status: value },
                    })
                }
            />
            <ApprovalList
                status={status}
                requests={requests}
                attachmentLabel="Surat orang tua"
            />
        </UserLayout>
    );
}
