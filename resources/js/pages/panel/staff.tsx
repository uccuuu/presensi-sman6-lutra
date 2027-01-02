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
import { Segmented, Select } from '@/components/user/form';
import { EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { update as updateAccount } from '@/routes/panel/accounts';
import {
    store as storePerson,
    update as updatePerson,
} from '@/routes/panel/people';
import { index } from '@/routes/panel/staff';

type Kind = 'guru' | 'pegawai' | 'pembina';
type HomeroomClass = { id: number; name: string; homeroom: string | null };
type Person = {
    user_id: number;
    username: string;
    code: number | null;
    name: string;
    gender: 'L' | 'P' | null;
    homeroom: { id: number; name: string } | null;
    position: string | null;
    is_coach: boolean;
    activities: string[];
    is_active: boolean;
    editable: boolean;
    device_limit: number;
    has_initial_password: boolean;
    devices: AccountDevice[];
};

/** Label tab, sebutan di kalimat, dan teks tombol tambah tiap jenis data. */
const KINDS: Record<Kind, [string, string, string]> = {
    guru: ['Guru', 'guru', 'Tambah guru'],
    pegawai: ['Tenaga kependidikan', 'tenaga kependidikan', 'Tambah tendik'],
    pembina: ['Pembina luar', 'pembina luar sekolah', 'Tambah pembina'],
};
/** Tugas di luar jabatan: wali kelas dan pembina kegiatan. */
const duties = (person: Person) =>
    [
        person.homeroom && `Wali kelas ${person.homeroom.name}`,
        person.is_coach &&
            `Pembina ${person.activities.join(', ') || 'kegiatan'}`,
    ]
        .filter(Boolean)
        .join(' · ');
const genderLabel = (gender: Person['gender']) =>
    gender === 'L' ? 'Laki-laki' : gender === 'P' ? 'Perempuan' : '-';

/**
 * Data guru, tenaga kependidikan, dan pembina dari luar sekolah (PA-07, FR-DATA-01, FR-ACT-05).
 * Kunci internal tenaga kependidikan tetap 'pegawai'.
 */
export default function Staff({
    people,
    filters,
    importColumns,
    classes,
}: {
    people: Paginated<Person>;
    filters: { jenis: Kind; q: string | null };
    importColumns: ImportColumn[];
    classes: HomeroomClass[];
}) {
    const kind = filters.jenis;
    const [label, noun, addLabel] = KINDS[kind];
    const idLabel = kind === 'pembina' ? 'Username' : 'NIP';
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
        [person.code && `Kode ${person.code}`, person.position, duties(person)]
            .filter(Boolean)
            .join(' · ') || genderLabel(person.gender);

    return (
        <UserLayout title="Data guru dan tenaga kependidikan" panel>
            <div
                role="tablist"
                aria-label="Jenis data"
                className="grid grid-cols-3 gap-1 rounded-md bg-card p-1 shadow-card min-[600px]:max-w-xl"
            >
                {(Object.keys(KINDS) as Kind[]).map((value) => (
                    <button
                        key={value}
                        type="button"
                        role="tab"
                        aria-selected={kind === value}
                        onClick={() => go({ jenis: value, q: null })}
                        className={cn(
                            'min-h-12 cursor-pointer rounded-sm px-1 text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            kind === value
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {KINDS[value][0]}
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
                            placeholder={`Cari ${kind === 'pembina' ? 'username' : 'NIP'} atau nama`}
                            onSearch={(q) => go({ q })}
                        />
                    </div>
                    <Toolbar>
                        {kind !== 'pembina' && (
                            <>
                                <TemplateButton kind={kind} />
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setImporting(true)}
                                >
                                    <Icon name="upload_file" />
                                    Impor Excel
                                </Button>
                            </>
                        )}
                        <Button type="button" onClick={() => setAdding(true)}>
                            <Icon name="add" />
                            {addLabel}
                        </Button>
                    </Toolbar>
                </div>
            </Panel>

            {people.total === 0 ? (
                <EmptyState
                    title={
                        filters.q
                            ? `${label} tidak ditemukan`
                            : `Belum ada data ${noun}`
                    }
                    description={
                        filters.q
                            ? `Coba ${idLabel} atau nama lain.`
                            : kind === 'pembina'
                              ? 'Pelatih dari luar sekolah hanya mendapat akses ke kegiatan yang dibinanya. Guru dan tenaga kependidikan yang membina cukup diberi tugas pembina di datanya.'
                              : `Impor data ${noun} dari berkas Excel untuk mulai mengelola presensi.`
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
                                        {person.username}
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
                            <Pagination page={people} noun={noun} />
                        </li>
                    </ul>
                    <Table
                        className="hidden min-[600px]:block"
                        head={
                            <tr>
                                <th className={TH}>{idLabel}</th>
                                <th className={TH}>Nama</th>
                                {kind === 'guru' && (
                                    <th
                                        className={cn(
                                            TH,
                                            'hidden min-[1400px]:table-cell',
                                        )}
                                    >
                                        Jenis kelamin
                                    </th>
                                )}
                                {kind !== 'pembina' && (
                                    <th className={TH}>Jabatan</th>
                                )}
                                {kind === 'guru' && (
                                    <th className={TH}>Kode</th>
                                )}
                                <th className={TH}>
                                    {kind === 'pembina'
                                        ? 'Kegiatan'
                                        : 'Tugas tambahan'}
                                </th>
                                <th className={TH}>Status</th>
                                <th className={cn(TH, 'text-right')}>
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        }
                        footer={<Pagination page={people} noun={noun} />}
                    >
                        {people.data.map((person) => (
                            <tr key={person.user_id}>
                                <td className={cn(TD, 'tabular-nums')}>
                                    {person.username}
                                </td>
                                <td className={cn(TD, 'text-base font-medium')}>
                                    {person.name}
                                </td>
                                {kind === 'guru' && (
                                    <td
                                        className={cn(
                                            TD,
                                            'hidden text-muted-foreground min-[1400px]:table-cell',
                                        )}
                                    >
                                        {genderLabel(person.gender)}
                                    </td>
                                )}
                                {kind !== 'pembina' && (
                                    <td className={TD}>
                                        {person.position || '-'}
                                    </td>
                                )}
                                {kind === 'guru' && (
                                    <td className={cn(TD, 'tabular-nums')}>
                                        {person.code ?? '-'}
                                    </td>
                                )}
                                <td className={TD}>{duties(person) || '-'}</td>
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
                    <DialogTitle>Tambah {noun}</DialogTitle>
                    <DialogDescription>
                        {kind === 'pembina'
                            ? 'Username dipakai untuk masuk dan tidak bisa diubah setelah disimpan.'
                            : 'NIP menjadi username dan tidak bisa diubah setelah disimpan.'}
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
                                    label={idLabel}
                                    error={errors.identifier}
                                >
                                    <Input
                                        id="identifier"
                                        name="identifier"
                                        inputMode={
                                            kind === 'pembina'
                                                ? 'text'
                                                : 'numeric'
                                        }
                                        autoCapitalize="none"
                                        placeholder={
                                            kind === 'pembina'
                                                ? 'Contoh: pelatih-karate'
                                                : undefined
                                        }
                                        maxLength={30}
                                        required
                                    />
                                </Field>
                                <PersonFields
                                    kind={kind}
                                    classes={classes}
                                    errors={errors}
                                />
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
                    <DialogTitle>Ubah data {noun}</DialogTitle>
                    <DialogDescription>
                        {idLabel} {editing?.username}
                    </DialogDescription>
                    {editing && (
                        <>
                            <EditPerson
                                kind={kind}
                                classes={classes}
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

            {kind !== 'pembina' && (
                <ImportDialog
                    key={kind}
                    kind={kind}
                    columns={importColumns}
                    open={importing}
                    onClose={() => setImporting(false)}
                />
            )}
            <CredentialsDialog />
        </UserLayout>
    );
}

function PersonFields({
    kind,
    classes,
    errors,
    person,
}: {
    kind: Kind;
    classes: HomeroomClass[];
    errors: Record<string, string | undefined>;
    person?: Person;
}) {
    const [gender, setGender] = useState<'L' | 'P'>(person?.gender ?? 'L');
    const [coach, setCoach] = useState<'1' | '0'>(person?.is_coach ? '1' : '0');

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
            {kind !== 'pembina' && (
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
                </Field>
            )}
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
            {kind === 'guru' && (
                <Field
                    id="homeroom_class_id"
                    label="Wali kelas"
                    error={errors.homeroom_class_id}
                >
                    <Select
                        id="homeroom_class_id"
                        name="homeroom_class_id"
                        defaultValue={person?.homeroom?.id ?? ''}
                    >
                        <option value="">Bukan wali kelas</option>
                        {classes.map((item) => {
                            const taken =
                                item.homeroom !== null &&
                                item.id !== person?.homeroom?.id;

                            return (
                                <option
                                    key={item.id}
                                    value={item.id}
                                    disabled={taken}
                                >
                                    {item.name}
                                    {taken && ` (${item.homeroom})`}
                                </option>
                            );
                        })}
                    </Select>
                </Field>
            )}
            {kind !== 'pembina' && (
                <div className="grid gap-2">
                    <span className="text-sm leading-none font-medium">
                        Pembina kegiatan
                    </span>
                    <Segmented
                        name="is_coach"
                        value={coach}
                        onChange={setCoach}
                        columns={2}
                        options={[
                            ['0', 'Tidak'],
                            ['1', 'Ya'],
                        ]}
                    />
                    <p className="text-sm font-medium text-muted-foreground">
                        Kegiatan yang dibina dipilih di menu Kelas kegiatan.
                    </p>
                    <InputError message={errors.is_coach} />
                </div>
            )}
        </>
    );
}

function EditPerson({
    kind,
    classes,
    person,
    onDone,
}: {
    kind: Kind;
    classes: HomeroomClass[];
    person: Person;
    onDone: () => void;
}) {
    const [active, setActive] = useState<'1' | '0'>(
        person.is_active ? '1' : '0',
    );
    const [activeError, setActiveError] = useState<string>();

    const saveAccount = () => {
        if ((active === '1') === person.is_active) {
            onDone();

            return;
        }
        router.put(
            updateAccount.url(person.user_id),
            { is_active: active === '1' },
            {
                preserveScroll: true,
                onSuccess: onDone,
                onError: (errors) => setActiveError(errors.is_active),
            },
        );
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
                    {kind !== 'pembina' && (
                        <Field
                            id="identifier"
                            label="NIP"
                            error={errors.identifier}
                        >
                            <Input
                                id="identifier"
                                name="identifier"
                                inputMode="numeric"
                                autoCapitalize="none"
                                defaultValue={person.username}
                                maxLength={30}
                                required
                            />
                            <p className="text-sm font-medium text-muted-foreground">
                                Dipakai sebagai username. Bila diubah, beri tahu
                                orangnya untuk masuk dengan NIP yang baru.
                            </p>
                        </Field>
                    )}
                    <PersonFields
                        kind={kind}
                        classes={classes}
                        errors={errors}
                        person={person}
                    />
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
                        <InputError message={activeError} />
                    </div>
                </>
            )}
        </Form>
    );
}
