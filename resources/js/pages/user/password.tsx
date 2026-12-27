import { PasswordForm } from '@/components/password-form';
import { Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { profil } from '@/routes';

/** Ganti kata sandi dari profil siswa dan guru. */
export default function Password({ passwordRules }: { passwordRules: string }) {
    return (
        <UserLayout title="Ganti kata sandi" back={profil.url()} width="narrow">
            <Panel>
                <PasswordForm rules={passwordRules} />
            </Panel>
        </UserLayout>
    );
}
