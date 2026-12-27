import { Form, usePage } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { edit as profile } from '@/routes/profile';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} & ManagePasskeysProps;

/** Keamanan akun panel: ganti kata sandi dan kelola passkey. */
export default function Security(props: Props) {
    const { auth } = usePage().props;
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <UserLayout title="Keamanan akun" back={profile.url()} panel>
            <div className="flex w-full max-w-2xl flex-col gap-4">
                <Panel title="Ganti kata sandi">
                    <Form
                        {...SecurityController.update.form()}
                        options={{ preserveScroll: true }}
                        resetOnError={[
                            'password',
                            'password_confirmation',
                            'current_password',
                        ]}
                        resetOnSuccess
                        onError={(errors) => {
                            if (errors.password) {
                                passwordInput.current?.focus();
                            }

                            if (errors.current_password) {
                                currentPasswordInput.current?.focus();
                            }
                        }}
                        className="flex flex-col gap-4"
                    >
                        {({ errors, processing }) => (
                            <>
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
                                        Kata sandi sekarang
                                    </Label>
                                    <PasswordInput
                                        id="current_password"
                                        ref={currentPasswordInput}
                                        name="current_password"
                                        autoComplete="current-password"
                                        required
                                        aria-invalid={!!errors.current_password}
                                    />
                                    <InputError
                                        message={errors.current_password}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="password">
                                        Kata sandi baru
                                    </Label>
                                    <PasswordInput
                                        id="password"
                                        ref={passwordInput}
                                        name="password"
                                        autoComplete="new-password"
                                        passwordrules={props.passwordRules}
                                        required
                                        aria-invalid={!!errors.password}
                                    />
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
                                        passwordrules={props.passwordRules}
                                        required
                                    />
                                    <InputError
                                        message={errors.password_confirmation}
                                    />
                                </div>
                                <Button
                                    disabled={processing}
                                    className="self-start max-[599px]:w-full"
                                    data-test="update-password-button"
                                >
                                    {processing && <Spinner />}
                                    Simpan kata sandi
                                </Button>
                            </>
                        )}
                    </Form>
                </Panel>
                <ManagePasskeys
                    canManagePasskeys={props.canManagePasskeys}
                    passkeys={props.passkeys}
                />
            </div>
        </UserLayout>
    );
}
