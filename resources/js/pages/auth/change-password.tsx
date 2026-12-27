import { Head } from '@inertiajs/react';
import { PasswordForm } from '@/components/password-form';

export default function ChangePassword({
    passwordRules,
}: {
    passwordRules: string;
}) {
    return (
        <>
            <Head title="Buat kata sandi baru" />
            <PasswordForm
                rules={passwordRules}
                currentLabel="Kata sandi dari sekolah"
                autoFocus
            />
        </>
    );
}

ChangePassword.layout = {
    title: 'Buat kata sandi baru',
    description:
        'Ini login pertama Anda. Ganti kata sandi sebelum memakai aplikasi.',
};
