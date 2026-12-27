import { PromotionForm } from '@/components/promotion-form';
import type { Promotion, PromotionStudent } from '@/components/promotion-form';
import { EmptyState } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { homeroom } from '@/routes';

/** Konfirmasi kenaikan kelas oleh wali kelas (FR-DATA-03). */
export default function TeacherPromotion({
    promotion,
    students,
}: {
    promotion: Promotion | null;
    students: PromotionStudent[];
}) {
    return (
        <UserLayout title="Kenaikan kelas" back={homeroom.url()}>
            {promotion ? (
                <PromotionForm promotion={promotion} students={students} />
            ) : (
                <EmptyState
                    title="Kenaikan kelas belum dibuka"
                    description="Admin akan membuka kenaikan kelas di akhir tahun ajaran. Anda akan mendapat notifikasi saat waktunya tiba."
                />
            )}
        </UserLayout>
    );
}
