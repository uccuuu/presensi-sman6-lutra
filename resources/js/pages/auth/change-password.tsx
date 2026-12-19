import { Form, Head, usePage } from '@inertiajs/react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

/** Ringkas aturan sandi (atribut passwordrules) menjadi kalimat untuk pengguna. */
function describeRules(rules: string): string {
    const length = /minlength:\s*(\d+)/.exec(rules)?.[1] ?? '8';
    const parts = [
        rules.includes('upper') && 'huruf besar',
        rules.includes('lower') && 'huruf kecil',
        rules.includes('digit') && 'angka',
        rules.includes('special') && 'simbol',
    ].filter(Boolean);

    return parts.length
        ? `Minimal ${length} karakter, memuat ${parts.join(', ')}.`
        : `Minimal ${length} karakter.`;
}

export default function ChangePassword({
    passwordRules,
}: {
    passwordRules: string;
}) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Buat kata sandi baru" />

            <Form
                {...SecurityController.update.form()}
                resetOnError
                className="flex flex-col gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        {/* Membantu pengelola sandi menyimpan sandi baru ke akun yang benar. */}
                        <input
                            type="text"
                            name="username"
                            autoComplete="username"
                            value={auth.user.username}
                            readOnly
                            hidden
                        />

                        <div className="grid gap-2">
                            <Label htmlFor="current_password">
                                Kata sandi dari sekolah
                            </Label>
                            <PasswordInput
                                id="current_password"
                                name="current_password"
                                autoComplete="current-password"
                                placeholder="Masukkan kata sandi lama"
                                autoFocus
                                required
                                aria-invalid={!!errors.current_password}
                            />
                            <InputError message={errors.current_password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Kata sandi baru</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                placeholder="Masukkan kata sandi baru"
                                passwordrules={passwordRules}
                                aria-describedby="password-note"
                                aria-invalid={!!errors.password}
                                required
                            />
                            <p
                                id="password-note"
                                className="text-sm font-medium text-muted-foreground"
                            >
                                {describeRules(passwordRules)}
                            </p>
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Ulangi kata sandi baru
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                placeholder="Ketik ulang kata sandi baru"
                                passwordrules={passwordRules}
                                aria-invalid={!!errors.password_confirmation}
                                required
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>

                        <Button
                            className="w-full"
                            disabled={processing}
                            data-test="change-password-button"
                        >
                            {processing && <Spinner />}
                            Simpan kata sandi
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ChangePassword.layout = {
    title: 'Buat kata sandi baru',
    description:
        'Ini login pertama Anda. Ganti kata sandi sebelum memakai aplikasi.',
};
