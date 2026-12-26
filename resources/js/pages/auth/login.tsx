import { Form, Head } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

type Props = {
    status?: string;
};

export default function Login({ status }: Props) {
    return (
        <>
            <Head title="Masuk" />

            {status && (
                <p className="rounded-md bg-status-hadir px-3 py-2 text-sm font-medium text-on-status-hadir">
                    {status}
                </p>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        {/* Aplikasi dipakai sebagai PWA di ponsel pribadi yang terikat ke akun, jadi sesi diingat. */}
                        <input type="hidden" name="remember" value="on" />

                        <div className="grid gap-2">
                            <Label htmlFor="username">NIP / NISN</Label>
                            <Input
                                id="username"
                                name="username"
                                required
                                autoFocus
                                autoComplete="username"
                                autoCapitalize="none"
                                placeholder="Masukkan NIP atau NISN"
                                aria-invalid={!!errors.username}
                                aria-describedby="username-error"
                            />
                            <InputError
                                id="username-error"
                                message={errors.username}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Kata sandi</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                                placeholder="Masukkan kata sandi"
                                aria-invalid={!!errors.password}
                                aria-describedby="password-error"
                            />
                            <InputError
                                id="password-error"
                                message={errors.password}
                            />
                        </div>

                        <div className="-mt-1 flex justify-end">
                            <ForgotPassword />
                        </div>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            Masuk
                        </Button>
                    </>
                )}
            </Form>

            <PasskeyVerify />
        </>
    );
}

function ForgotPassword() {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button type="button" variant="ghost" size="sm">
                    Lupa kata sandi?
                </Button>
            </DialogTrigger>
            <DialogContent size="sm" className="text-center">
                <span className="mx-auto flex size-12 items-center justify-center rounded-md bg-accent text-primary">
                    <Icon name="help" />
                </span>
                <DialogTitle className="px-10">Lupa kata sandi</DialogTitle>
                <DialogDescription>
                    Hubungi admin sekolah untuk mengatur ulang kata sandi.
                </DialogDescription>
                <DialogClose asChild>
                    <Button className="w-full">Tutup</Button>
                </DialogClose>
            </DialogContent>
        </Dialog>
    );
}

Login.layout = {
    title: 'Masuk',
    description: 'Gunakan akun dari sekolah',
};
