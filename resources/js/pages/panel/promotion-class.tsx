import { PromotionForm } from '@/components/promotion-form';
import type { Promotion, PromotionStudent } from '@/components/promotion-form';
import UserLayout from '@/layouts/user-layout';
import { index } from '@/routes/panel/promotions';

/** Admin mengisi keputusan kenaikan kelas untuk kelas tanpa wali kelas (FR-DATA-03). */
export default function PromotionClass({
    promotion,
    students,
}: {
    promotion: Promotion;
    students: PromotionStudent[];
}) {
    return (
        <UserLayout
            title={`Kenaikan Kelas ${promotion.class}`}
            back={index.url()}
            panel
        >
            <PromotionForm promotion={promotion} students={students} />
        </UserLayout>
    );
}
