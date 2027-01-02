import { Form, router } from '@inertiajs/react';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import InputError from '@/components/input-error';
import {
    ActiveChip,
    ConfirmDialog,
    CredentialsDialog,
    FormActions,
    TD,
    TH,
    Table,
} from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Segmented } from '@/components/user/form';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import {
    resetDevices,
    resetPassword,
    update as updateAccount,
} from '@/routes/panel/accounts';
import { rename, role as updateRole, store } from '@/routes/panel/admins';

type RoleName = 'super_admin' | 'admin' | 'kepala_sekolah';
type Account = {
    id: number;
    name: string;
    username: string;
    role: RoleName;
    is_active: boolean;
};
type Action = 'name' | 'role' | 'password' | 'devices' | 'active';

const ROLES: Record<RoleName, [string, IconName]> = {
    super_admin: ['Super Admin', 'manage_accounts'],
    admin: ['Admin', 'badge'],
    kepala_sekolah: ['Kepala Sekolah', 'person'],
};
function RoleChip({ role }: { role: RoleName }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-sm px-2 py-1 text-label-sm whitespace-nowrap',
                role === 'super_admin'
                    ? 'bg-navy text-white'
                    : 'bg-accent text-primary',
            )}
        >
            <Icon name={ROLES[role][1]} className="text-base" />
            {ROLES[role][0]}
        </span>
    );
}

/**
 * Akun pimpinan (PA-18, FR-AUTH-06): Super Admin mengelola admin dan kepala sekolah, Admin hanya kepala sekolah,
 * dan kepala sekolah hanya mereset sandi admin.
 */
export default function Admins({
    users,
    canManageAdmins,
    passwordOnly,
}: {
    users: Account[];
    canManageAdmins: boolean;
    passwordOnly: boolean;
}) {
    const principalActive = users.some(
        (account) => account.role === 'kepala_sekolah' && account.is_active,
    );
    const [adding, setAdding] = useState(false);
    const [target, setTarget] = useState<{
        account: Account;
        action: Action;
    } | null>(null);
    const close = () => setTarget(null);
    const done = { preserveScroll: true, preserveState: true, onFinish: close };

    const actions = (account: Account) =>
        account.role === 'super_admin' ? (
            <span className="inline-block w-32 text-sm font-medium whitespace-normal text-muted-foreground">
                Tidak bisa diubah dari panel
            </span>
        ) : passwordOnly ? (
            <Button
                type="button"
                variant="outline"
                onClick={() => setTarget({ account, action: 'password' })}
            >
                <Icon name="lock" />
                Reset sandi
            </Button>
        ) : (
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        aria-label={`Tindakan untuk ${account.name}`}
                        className="inline-flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-md text-primary hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <Icon name="more_vert" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-52">
                    {(
                        [
                            ['name', 'Ubah nama', 'edit'],
                            ...(canManageAdmins
                                ? [['role', 'Ubah peran', 'swap_horiz']]
                                : []),
                            ['password', 'Reset kata sandi', 'lock'],
                            ['devices', 'Reset perangkat', 'smartphone'],
                            [
                                'active',
                                account.is_active ? 'Nonaktifkan' : 'Aktifkan',
                                account.is_active
                                    ? 'do_not_disturb_on'
                                    : 'check_circle',
                            ],
                        ] as [Action, string, IconName][]
                    ).map(([action, label, icon]) => (
                        <DropdownMenuItem
                            key={action}
                            className={cn(
                                'min-h-12 cursor-pointer px-3 text-base',
                                action === 'active' &&
                                    account.is_active &&
                                    'text-destructive focus:text-destructive',
                            )}
                            onSelect={() => setTarget({ account, action })}
                        >
                            <Icon name={icon} className="text-xl" />
                            {label}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
        );

    return (
        <UserLayout
            title={
                canManageAdmins
                    ? 'Akun admin dan kepala sekolah'
                    : passwordOnly
                      ? 'Akun admin'
                      : 'Akun kepala sekolah'
            }
            panel
        >
            {passwordOnly ? (
                <p className="text-sm font-medium text-muted-foreground">
                    Bila admin lupa kata sandi atau akunnya terkunci, reset
                    sandinya di sini lalu berikan sandi barunya langsung ke
                    orangnya. Setiap reset tercatat di Riwayat aktivitas.
                </p>
            ) : canManageAdmins || !principalActive ? (
                <Button
                    type="button"
                    className="min-[840px]:self-end"
                    onClick={() => setAdding(true)}
                >
                    <Icon name="add" />
                    {canManageAdmins ? 'Tambah akun' : 'Tambah kepala sekolah'}
                </Button>
            ) : (
                <p className="text-sm font-medium text-muted-foreground">
                    Sekolah hanya punya satu akun kepala sekolah. Bila kepala
                    sekolah berganti, nonaktifkan akun lama lalu tambahkan yang
                    baru.
                </p>
            )}

            <ul className="flex flex-col gap-2 min-[840px]:hidden">
                {users.map((account) => (
                    <li
                        key={account.id}
                        className="flex items-start gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                    >
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-label-lg">
                                {account.name}
                            </p>
                            <p className="truncate text-sm font-medium text-muted-foreground">
                                {account.username}
                            </p>
                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                <RoleChip role={account.role} />
                                <ActiveChip active={account.is_active} />
                            </div>
                            {account.role === 'super_admin' && (
                                <p className="mt-2 text-sm font-medium text-muted-foreground">
                                    Tidak bisa diubah dari panel
                                </p>
                            )}
                        </div>
                        {account.role !== 'super_admin' && actions(account)}
                    </li>
                ))}
            </ul>

            <Table
                className="hidden min-[840px]:block"
                head={
                    <tr>
                        <th className={TH}>Nama</th>
                        <th className={TH}>Username</th>
                        <th className={TH}>Peran</th>
                        <th className={TH}>Status</th>
                        <th className={cn(TH, 'text-right')}>
                            <span className="sr-only">Aksi</span>
                        </th>
                    </tr>
                }
            >
                {users.map((account) => (
                    <tr key={account.id}>
                        <td className={cn(TD, 'text-base font-medium')}>
                            {account.name}
                        </td>
                        <td className={cn(TD, 'text-muted-foreground')}>
                            {account.username}
                        </td>
                        <td className={TD}>
                            <RoleChip role={account.role} />
                        </td>
                        <td className={TD}>
                            <ActiveChip active={account.is_active} />
                        </td>
                        <td
                            className={cn(
                                TD,
                                'py-1 text-right whitespace-nowrap',
                            )}
                        >
                            {actions(account)}
                        </td>
                    </tr>
                ))}
            </Table>

            <Dialog open={adding} onOpenChange={setAdding}>
                <DialogContent>
                    <DialogTitle>
                        {canManageAdmins
                            ? 'Tambah akun'
                            : 'Tambah kepala sekolah'}
                    </DialogTitle>
                    <DialogDescription>
                        Sandi awal hanya ditampilkan sekali setelah disimpan.
                        Pemilik akun bisa menggantinya di Akun saya.
                    </DialogDescription>
                    <Form
                        {...store.form()}
                        onSuccess={() => setAdding(false)}
                        className="flex flex-col gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Field
                                    id="name"
                                    label="Nama lengkap"
                                    error={errors.name}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        maxLength={150}
                                        required
                                    />
                                </Field>
                                <Field
                                    id="identifier"
                                    label="NIP atau username"
                                    error={errors.identifier}
                                >
                                    <Input
                                        id="identifier"
                                        name="identifier"
                                        maxLength={30}
                                        required
                                        autoCapitalize="none"
                                    />
                                </Field>
                                {canManageAdmins ? (
                                    <RoleField error={errors.role} />
                                ) : (
                                    <>
                                        <input
                                            type="hidden"
                                            name="role"
                                            value="kepala_sekolah"
                                        />
                                        <InputError message={errors.role} />
                                    </>
                                )}
                                <FormActions
                                    processing={processing}
                                    onCancel={() => setAdding(false)}
                                />
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={target?.action === 'name'}
                onOpenChange={(open) => !open && close()}
            >
                <DialogContent>
                    <DialogTitle>Ubah nama</DialogTitle>
                    <DialogDescription>
                        Username {target?.account.username} tidak berubah.
                    </DialogDescription>
                    {target && (
                        <Form
                            {...rename.form(target.account.id)}
                            options={{ preserveScroll: true }}
                            onSuccess={close}
                            className="flex flex-col gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Field
                                        id="new-name"
                                        label="Nama lengkap beserta gelar"
                                        error={errors.name}
                                    >
                                        <Input
                                            id="new-name"
                                            name="name"
                                            defaultValue={target.account.name}
                                            maxLength={150}
                                            required
                                        />
                                    </Field>
                                    <FormActions
                                        processing={processing}
                                        onCancel={close}
                                    />
                                </>
                            )}
                        </Form>
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={target?.action === 'role'}
                onOpenChange={(open) => !open && close()}
            >
                <DialogContent>
                    <DialogTitle>Ubah peran</DialogTitle>
                    <DialogDescription>
                        {target?.account.name}. Peran lain seperti guru tetap
                        dipertahankan.
                    </DialogDescription>
                    {target && (
                        <Form
                            {...updateRole.form(target.account.id)}
                            options={{ preserveScroll: true }}
                            onSuccess={close}
                            className="flex flex-col gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <RoleField
                                        error={errors.role}
                                        initial={target.account.role}
                                    />
                                    <Button disabled={processing}>
                                        {processing && <Spinner />}
                                        Simpan peran
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={target?.action === 'password'}
                title={`Reset kata sandi ${target?.account.name ?? ''}?`}
                description="Sandi lama tidak berlaku lagi. Sandi awal baru hanya ditampilkan sekali."
                confirm="Reset sandi"
                onCancel={close}
                onConfirm={() =>
                    target &&
                    router.put(resetPassword.url(target.account.id), {}, done)
                }
            />
            <ConfirmDialog
                open={target?.action === 'devices'}
                title={`Reset perangkat ${target?.account.name ?? ''}?`}
                description="Semua perangkat terdaftar dihapus. Pengguna bisa masuk lagi dari perangkat baru."
                confirm="Reset perangkat"
                destructive
                onCancel={close}
                onConfirm={() =>
                    target &&
                    router.delete(resetDevices.url(target.account.id), done)
                }
            />
            <ConfirmDialog
                open={target?.action === 'active'}
                title={`${target?.account.is_active ? 'Nonaktifkan' : 'Aktifkan'} akun ${target?.account.name ?? ''}?`}
                description={
                    target?.account.is_active
                        ? 'Akun nonaktif tidak bisa masuk sampai diaktifkan lagi.'
                        : 'Akun bisa dipakai masuk lagi.'
                }
                confirm={target?.account.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                destructive={target?.account.is_active}
                onCancel={close}
                onConfirm={() =>
                    target &&
                    router.put(
                        updateAccount.url(target.account.id),
                        { is_active: !target.account.is_active },
                        done,
                    )
                }
            />

            <CredentialsDialog />
        </UserLayout>
    );
}

function RoleField({
    error,
    initial = 'admin',
}: {
    error?: string;
    initial?: RoleName;
}) {
    const [value, setValue] = useState<'admin' | 'kepala_sekolah'>(
        initial === 'kepala_sekolah' ? 'kepala_sekolah' : 'admin',
    );

    return (
        <div className="grid gap-2">
            <span className="text-sm leading-none font-medium">Peran</span>
            <Segmented
                name="role"
                value={value}
                onChange={setValue}
                columns={2}
                options={[
                    ['admin', 'Admin'],
                    ['kepala_sekolah', 'Kepala Sekolah'],
                ]}
            />
            <InputError message={error} />
        </div>
    );
}
