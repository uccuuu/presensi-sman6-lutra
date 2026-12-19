import { Form, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import UserLayout from '@/layouts/user-layout';
import { profil } from '@/routes';
import { update } from '@/routes/user-password';

/** Ganti kata sandi dari profil, memakai endpoint yang sama dengan pengaturan keamanan. */
export default function Password() {
    const { auth } = usePage().props;

    return (
        <UserLayout title="Ganti kata sandi" back={profil.url()} width="narrow">
            <Form
                {...update.form()}
                resetOnError
                resetOnSuccess
                className="flex flex-col gap-4 rounded-lg border border-border bg-card p-4 shadow-card"
            >
                {({ processing, errors, recentlySuccessful }) => (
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
                                name="current_password"
                                autoComplete="current-password"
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
                                required
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>
                        {recentlySuccessful && (
                            <p
                                role="status"
                                className="rounded-md bg-status-hadir px-3 py-2 text-sm font-medium text-on-status-hadir"
                            >
                                Kata sandi berhasil diganti.
                            </p>
                        )}
                        <Button disabled={processing} className="w-full">
                            {processing && <Spinner />}
                            Simpan kata sandi
                        </Button>
                    </>
                )}
            </Form>
        </UserLayout>
    );
}
