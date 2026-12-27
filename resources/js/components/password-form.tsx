import { Form, usePage } from '@inertiajs/react';
import { Field } from '@/components/field';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/user-password';

/** Ringkas aturan sandi (atribut passwordrules) menjadi kalimat untuk pengguna. */
function describeRules(rules: string): string {
    const length = /minlength:\s*(\d+)/.exec(rules)?.[1] ?? '8';
    const parts = [
        rules.includes('upper') ? 'huruf besar dan kecil' : 'huruf',
        rules.includes('digit') && 'angka',
        rules.includes('special') && 'simbol',
    ].filter((part) => part !== false);

    return `Minimal ${length} karakter, memuat ${new Intl.ListFormat('id').format(parts)}.`;
}

/** Formulir ganti kata sandi untuk login pertama, profil pengguna, dan akun panel. */
export function PasswordForm({
    rules,
    askCurrent = true,
    autoFocus = false,
}: {
    rules: string;
    /** Login pertama tidak meminta sandi lama lagi. */
    askCurrent?: boolean;
    autoFocus?: boolean;
}) {
    const { auth } = usePage().props;

    return (
        <Form
            {...update.form()}
            options={{ preserveScroll: true }}
            resetOnError
            resetOnSuccess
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
                    {askCurrent && (
                        <Field
                            id="current_password"
                            label="Kata sandi sekarang"
                            error={errors.current_password}
                        >
                            <PasswordInput
                                id="current_password"
                                name="current_password"
                                autoComplete="current-password"
                                autoFocus={autoFocus}
                                required
                                aria-invalid={!!errors.current_password}
                            />
                        </Field>
                    )}
                    <Field
                        id="password"
                        label="Kata sandi baru"
                        error={errors.password}
                    >
                        <PasswordInput
                            id="password"
                            name="password"
                            autoComplete="new-password"
                            autoFocus={autoFocus && !askCurrent}
                            passwordrules={rules}
                            aria-describedby="password-note"
                            aria-invalid={!!errors.password}
                            required
                        />
                        <p
                            id="password-note"
                            className="text-sm font-medium text-muted-foreground"
                        >
                            {describeRules(rules)}
                        </p>
                    </Field>
                    <Field
                        id="password_confirmation"
                        label="Ulangi kata sandi baru"
                        error={errors.password_confirmation}
                    >
                        <PasswordInput
                            id="password_confirmation"
                            name="password_confirmation"
                            autoComplete="new-password"
                            passwordrules={rules}
                            aria-invalid={!!errors.password_confirmation}
                            required
                        />
                    </Field>
                    <Button className="w-full" disabled={processing}>
                        {processing && <Spinner />}
                        Simpan kata sandi
                    </Button>
                </>
            )}
        </Form>
    );
}
