import { Form, router } from '@inertiajs/react';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { AccountSection } from '@/components/panel/account-section';
import type { AccountDevice } from '@/components/panel/account-section';
import { ImportDialog, TemplateButton } from '@/components/panel/import-dialog';
import type { ImportColumn } from '@/components/panel/import-dialog';
import {
    ActiveChip,
    CredentialsDialog,
    EditButton,
    Pagination,
    SearchInput,
    TD,
    TH,
    Table,
    Toolbar,
} from '@/components/panel/ui';
import type { Paginated } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Segmented } from '@/components/user/form';
import { EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { update as updateAccount } from '@/routes/panel/accounts';
import {
    store as storePerson,
    update as updatePerson,
} from '@/routes/panel/people';
import { index } from '@/routes/panel/staff';

type Kind = 'guru' | 'pegawai';
type Person = {
    user_id: number;
    nip: string;
    code: number | null;
    name: string;
    gender: 'L' | 'P' | null;
    homeroom: string | null;
    position: string | null;
    is_active: boolean;
    editable: boolean;
    roles: string[];
    device_limit: number;
    has_initial_password: boolean;
    devices: AccountDevice[];
};

const NOUN: Record<Kind, string> = {
    guru: 'guru',
    pegawai: 'tenaga kependidikan',
};
/** Peran yang bisa ditambahkan admin pada akun guru; peran guru sendiri selalu tetap. */
const EXTRA_ROLES: [string, string][] = [
    ['wali_kelas', 'Wali kelas'],
    ['pembina', 'Pembina kegiatan'],
];
const genderLabel = (gender: Person['gender']) =>
    gender === 'L' ? 'Laki-laki' : gender === 'P' ? 'Perempuan' : '-';

/** Data guru dan tenaga kependidikan (PA-07, FR-DATA-01). Kunci internal tetap 'pegawai'. */
export default function Staff({
    people,
    filters,
    importColumns,
}: {
    people: Paginated<Person>;
    filters: { jenis: Kind; q: string | null };
    importColumns: ImportColumn[];
}) {
    const kind = filters.jenis;
    const [adding, setAdding] = useState(false);
    const [importing, setImporting] = useState(false);
    const [editing, setEditing] = useState<Person | null>(null);
    const go = (changes: Partial<{ jenis: Kind; q: string | null }>) =>
        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries({ ...filters, ...changes }).filter(
                    ([, value]) => value,
                ),
            ),
            { preserveState: true, replace: true },
        );
    const detail = (person: Person) =>
        kind === 'guru'
            ? [
                  person.code && `Kode ${person.code}`,
                  person.position,
                  person.homeroom && `Wali kelas ${person.homeroom}`,
              ]
                  .filter(Boolean)
                  .join(' · ') || genderLabel(person.gender)
            : (person.position ?? '-');

    return (
        <UserLayout title="Data guru dan tenaga kependidikan" panel>
            <div
                role="tablist"
                aria-label="Jenis data"
                className="grid grid-cols-2 gap-1 rounded-md bg-card p-1 shadow-card min-[600px]:max-w-sm"
            >
                {(['guru', 'pegawai'] as const).map((value) => (
                    <button
                        key={value}
                        type="button"
                        role="tab"
                        aria-selected={kind === value}
                        onClick={() => go({ jenis: value, q: null })}
                        className={cn(
                            'min-h-12 cursor-pointer rounded-sm text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            kind === value
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {value === 'guru' ? 'Guru' : 'Tenaga kependidikan'}
                    </button>
                ))}
            </div>

            <Panel>
                {/* Cari, unduh templat, impor, dan tambah sejajar seperti Data siswa. */}
                <div className="flex flex-col gap-3 min-[840px]:flex-row min-[840px]:flex-wrap min-[840px]:items-center">
                    <div className="flex min-w-0 min-[840px]:min-w-[14rem] min-[840px]:flex-1">
                        <SearchInput
                            key={kind}
                            value={filters.q ?? ''}
                            placeholder="Cari NIP atau nama"
                            onSearch={(q) => go({ q })}
                        />
                    </div>
                    <Toolbar>
                        <TemplateButton kind={kind} />
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setImporting(true)}
                        >
                            <Icon name="upload_file" />
                            Impor Excel
                        </Button>
                        <Button
                            type="button"
                            className="min-[380px]:col-span-2"
                            onClick={() => setAdding(true)}
                        >
                            <Icon name="add" />
                            {kind === 'guru' ? 'Tambah guru' : 'Tambah tendik'}
                        </Button>
                    </Toolbar>
                </div>
            </Panel>

            {people.total === 0 ? (
                <EmptyState
                    title={
                        filters.q
                            ? `${kind === 'guru' ? 'Guru' : 'Tenaga kependidikan'} tidak ditemukan`
                            : `Belum ada data ${NOUN[kind]}`
                    }
                    description={
                        filters.q
                            ? 'Coba NIP atau nama lain.'
                            : `Impor data ${NOUN[kind]} dari berkas Excel untuk mulai mengelola presensi.`
                    }
                />
            ) : (
                <>
                    <ul className="flex flex-col gap-2 min-[600px]:hidden">
                        {people.data.map((person) => (
                            <li
                                key={person.user_id}
                                className="flex items-center gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-label-lg">
                                        {person.name}
                                    </p>
                                    <p className="truncate text-sm font-medium text-muted-foreground tabular-nums">
                                        {person.nip}
                                    </p>
                                    <p className="truncate text-sm font-medium text-muted-foreground">
                                        {detail(person)}
                                    </p>
                                    <div className="mt-2">
                                        <ActiveChip active={person.is_active} />
                                    </div>
                                </div>
                                {person.editable && (
                                    <EditButton
                                        label={`Ubah ${person.name}`}
                                        onClick={() => setEditing(person)}
                                    />
                                )}
                            </li>
                        ))}
                        <li className="overflow-hidden rounded-lg border border-border bg-card shadow-card">
                            <Pagination page={people} noun={NOUN[kind]} />
                        </li>
                    </ul>
                    <Table
                        className="hidden min-[600px]:block"
                        head={
                            <tr>
                                <th className={TH}>NIP</th>
                                <th className={TH}>Nama</th>
                                <th
                                    className={cn(
                                        TH,
                                        'hidden min-[840px]:table-cell',
                                    )}
                                >
                                    Jenis kelamin
                                </th>
                                <th className={TH}>Jabatan</th>
                                {kind === 'guru' && (
                                    <th className={TH}>Kode</th>
                                )}
                                {kind === 'guru' && (
                                    <th className={TH}>Wali kelas</th>
                                )}
                                <th className={TH}>Status</th>
                                <th className={cn(TH, 'text-right')}>
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        }
                        footer={<Pagination page={people} noun={NOUN[kind]} />}
                    >
                        {people.data.map((person) => (
                            <tr key={person.user_id}>
                                <td className={cn(TD, 'tabular-nums')}>
                                    {person.nip}
                                </td>
                                <td className={cn(TD, 'text-base font-medium')}>
                                    {person.name}
                                </td>
                                <td
                                    className={cn(
                                        TD,
                                        'hidden text-muted-foreground min-[840px]:table-cell',
                                    )}
                                >
                                    {genderLabel(person.gender)}
                                </td>
                                <td className={TD}>{person.position || '-'}</td>
                                {kind === 'guru' && (
                                    <td className={cn(TD, 'tabular-nums')}>
                                        {person.code ?? '-'}
                                    </td>
                                )}
                                {kind === 'guru' && (
                                    <td className={TD}>
                                        {person.homeroom || '-'}
                                    </td>
                                )}
                                <td className={TD}>
                                    <ActiveChip active={person.is_active} />
                                </td>
                                <td className={cn(TD, 'py-1 text-right')}>
                                    {person.editable ? (
                                        <EditButton
                                            label={`Ubah ${person.name}`}
                                            onClick={() => setEditing(person)}
                                        />
                                    ) : (
                                        <span className="text-sm font-medium text-muted-foreground">
                                            Diatur Super Admin
                                        </span>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </Table>
                </>
            )}

            <Dialog open={adding} onOpenChange={setAdding}>
                <DialogContent>
                    <DialogTitle>Tambah {NOUN[kind]}</DialogTitle>
                    <DialogDescription>
                        NIP menjadi username dan tidak bisa diubah setelah
                        disimpan.
                    </DialogDescription>
                    <Form
                        {...storePerson.form(kind)}
                        onSuccess={() => setAdding(false)}
                        className="flex flex-col gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Field
                                    id="identifier"
                                    label="NIP"
                                    error={errors.identifier}
                                >
                                    <Input
                                        id="identifier"
                                        name="identifier"
                                        inputMode="numeric"
                                        maxLength={30}
                                        required
                                    />
                                </Field>
                                <PersonFields kind={kind} errors={errors} />
                                <Button disabled={processing}>
                                    {processing && <Spinner />}
                                    Simpan
                                </Button>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
                    <DialogTitle>Ubah data {NOUN[kind]}</DialogTitle>
                    <DialogDescription>NIP {editing?.nip}</DialogDescription>
                    {editing && (
                        <>
                            <EditPerson
                                kind={kind}
                                person={editing}
                                onDone={() => setEditing(null)}
                            />
                            <AccountSection
                                userId={editing.user_id}
                                name={editing.name}
                                deviceLimit={editing.device_limit}
                                hasInitialPassword={
                                    editing.has_initial_password
                                }
                                devices={editing.devices}
                                formId="edit-person"
                                onDeleted={() => setEditing(null)}
                            />
                        </>
                    )}
                </DialogContent>
            </Dialog>

            <ImportDialog
                key={kind}
                kind={kind}
                columns={importColumns}
                open={importing}
                onClose={() => setImporting(false)}
            />
            <CredentialsDialog />
        </UserLayout>
    );
}

function PersonFields({
    kind,
    errors,
    person,
}: {
    kind: Kind;
    errors: Record<string, string | undefined>;
    person?: Person;
}) {
    const [gender, setGender] = useState<'L' | 'P'>(person?.gender ?? 'L');

    return (
        <>
            <Field id="name" label="Nama lengkap" error={errors.name}>
                <Input
                    id="name"
                    name="name"
                    defaultValue={person?.name}
                    maxLength={150}
                    required
                />
            </Field>
            {kind === 'guru' && (
                <div className="grid gap-2">
                    <span className="text-sm leading-none font-medium">
                        Jenis kelamin
                    </span>
                    <Segmented
                        name="gender"
                        value={gender}
                        onChange={setGender}
                        columns={2}
                        options={[
                            ['L', 'Laki-laki'],
                            ['P', 'Perempuan'],
                        ]}
                    />
                    <InputError message={errors.gender} />
                </div>
            )}
            <Field
                id="position"
                label={kind === 'guru' ? 'Jabatan' : 'Jabatan (opsional)'}
                error={errors.position}
            >
                <Input
                    id="position"
                    name="position"
                    defaultValue={person?.position ?? ''}
                    maxLength={100}
                    required={kind === 'guru'}
                    placeholder={
                        kind === 'guru'
                            ? 'Contoh: Guru mata pelajaran'
                            : 'Contoh: Tata usaha'
                    }
                />
                {kind !== 'guru' && (
                    <p className="text-sm font-medium text-muted-foreground">
                        Kosongkan bila tidak ada; tampil sebagai "-".
                    </p>
                )}
            </Field>
            {kind === 'guru' && (
                <Field
                    id="code"
                    label="Kode guru (opsional)"
                    error={errors.code}
                >
                    <Input
                        id="code"
                        name="code"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={999}
                        defaultValue={person?.code ?? ''}
                        className="w-32"
                    />
                    <p className="text-sm font-medium text-muted-foreground">
                        Nomor guru di pembagian tugas, dipakai saat impor jadwal
                        pelajaran.
                    </p>
                </Field>
            )}
        </>
    );
}

function EditPerson({
    kind,
    person,
    onDone,
}: {
    kind: Kind;
    person: Person;
    onDone: () => void;
}) {
    const [active, setActive] = useState<'1' | '0'>(
        person.is_active ? '1' : '0',
    );
    const initialExtras = EXTRA_ROLES.map(([role]) => role).filter((role) =>
        person.roles.includes(role),
    );
    const [extras, setExtras] = useState<string[]>(initialExtras);
    const [roleError, setRoleError] = useState<string>();

    const saveAccount = () => {
        const changes: { is_active?: boolean; roles?: string[] } = {};
        if ((active === '1') !== person.is_active) {
            changes.is_active = active === '1';
        }
        if (kind === 'guru' && extras.join() !== initialExtras.join()) {
            changes.roles = ['guru', ...extras];
        }
        if (Object.keys(changes).length === 0) {
            onDone();

            return;
        }
        router.put(updateAccount.url(person.user_id), changes, {
            preserveScroll: true,
            onSuccess: onDone,
            onError: (errors) => setRoleError(errors.roles),
        });
    };

    return (
        <Form
            {...updatePerson.form(person.user_id)}
            id="edit-person"
            options={{ preserveScroll: true }}
            onSuccess={saveAccount}
            className="flex flex-col gap-4"
        >
            {({ errors }) => (
                <>
                    <PersonFields kind={kind} errors={errors} person={person} />
                    {kind === 'guru' && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm leading-none font-medium">
                                Peran tambahan
                            </legend>
                            <div className="grid grid-cols-2 gap-2">
                                {EXTRA_ROLES.map(([role, label]) => {
                                    const on = extras.includes(role);

                                    return (
                                        <label
                                            key={role}
                                            className={cn(
                                                'flex min-h-12 cursor-pointer items-center justify-center rounded-md border px-2 text-center text-label-md focus-within:ring-2 focus-within:ring-ring',
                                                on
                                                    ? 'border-2 border-primary bg-accent text-primary'
                                                    : 'border-input bg-background',
                                            )}
                                        >
                                            <input
                                                type="checkbox"
                                                checked={on}
                                                onChange={() =>
                                                    setExtras(
                                                        EXTRA_ROLES.map(
                                                            ([r]) => r,
                                                        ).filter((r) =>
                                                            r === role
                                                                ? !on
                                                                : extras.includes(
                                                                      r,
                                                                  ),
                                                        ),
                                                    )
                                                }
                                                className="sr-only"
                                            />
                                            {label}
                                        </label>
                                    );
                                })}
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Wali kelas juga otomatis diberikan saat guru
                                dipilih sebagai wali di Data siswa dan kelas.
                            </p>
                            <InputError message={roleError} />
                        </fieldset>
                    )}
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">
                            Status akun
                        </span>
                        <Segmented
                            name="status_view"
                            value={active}
                            onChange={setActive}
                            columns={2}
                            options={[
                                ['1', 'Aktif'],
                                ['0', 'Nonaktif'],
                            ]}
                        />
                        <p className="text-sm font-medium text-muted-foreground">
                            Akun nonaktif tidak bisa masuk, tetapi riwayat
                            presensinya tetap tersimpan.
                        </p>
                    </div>
                </>
            )}
        </Form>
    );
}
