import { Form, Link, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { edit as security } from '@/routes/security';

/** Akun saya untuk pengguna panel (admin, kepala sekolah, pembina): nama, email, dan tautan keamanan. */
export default function Profile() {
    const { auth } = usePage().props;
    const canRename = (auth.roles as string[]).some((role) =>
        ['admin', 'super_admin'].includes(role),
    );

    return (
        <UserLayout title="Akun saya" panel>
            <div className="flex w-full max-w-2xl flex-col gap-4">
                <Panel title="Profil">
                    <Form
                        {...ProfileController.update.form()}
                        options={{ preserveScroll: true }}
                        className="flex flex-col gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Nama lengkap</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        defaultValue={auth.user.name}
                                        required
                                        readOnly={!canRename}
                                        autoComplete="name"
                                        aria-invalid={!!errors.name}
                                    />
                                    {!canRename && (
                                        <p className="text-sm font-medium text-muted-foreground">
                                            Nama hanya bisa diubah admin.
                                            Hubungi admin bila ada salah tulis.
                                        </p>
                                    )}
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="email">
                                        Email (opsional)
                                    </Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        name="email"
                                        defaultValue={auth.user.email ?? ''}
                                        autoComplete="email"
                                        aria-invalid={!!errors.email}
                                    />
                                    <InputError message={errors.email} />
                                </div>
                                <Button
                                    disabled={processing}
                                    className="self-start max-[599px]:w-full"
                                    data-test="update-profile-button"
                                >
                                    {processing && <Spinner />}
                                    Simpan profil
                                </Button>
                            </>
                        )}
                    </Form>
                </Panel>
                <Panel title="Keamanan">
                    <Link
                        href={security.url()}
                        className="-mx-2 flex min-h-12 items-center gap-3 rounded-md px-2 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <Icon name="lock" className="text-primary" />
                        <span className="flex-1 text-label-lg">
                            Kata sandi dan passkey
                        </span>
                        <Icon
                            name="chevron_right"
                            className="text-muted-foreground"
                        />
                    </Link>
                </Panel>
            </div>
        </UserLayout>
    );
}
