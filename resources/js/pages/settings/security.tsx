import { PasswordForm } from '@/components/password-form';
import { Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { edit as profile } from '@/routes/profile';

/** Keamanan akun panel: ganti kata sandi. */
export default function Security({ passwordRules }: { passwordRules: string }) {
    return (
        <UserLayout title="Keamanan akun" back={profile.url()} panel>
            <div className="w-full max-w-2xl">
                <Panel title="Ganti kata sandi">
                    <PasswordForm rules={passwordRules} />
                </Panel>
            </div>
        </UserLayout>
    );
}
