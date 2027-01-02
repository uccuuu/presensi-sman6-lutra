import { Form, Link, router, usePage } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { AccountSection } from '@/components/panel/account-section';
import type { AccountDevice } from '@/components/panel/account-section';
import { ImportDialog, TemplateButton } from '@/components/panel/import-dialog';
import type { ImportColumn } from '@/components/panel/import-dialog';
import { FileImportDialog } from '@/components/panel/file-import-dialog';
import {
    ConfirmDialog,
    CredentialsDialog,
    DeleteButton,
    EditButton,
    FormActions,
    Pagination,
    SearchInput,
    Table,
    TD,
    TH,
    Toolbar,
} from '@/components/panel/ui';
import type { Paginated } from '@/components/panel/ui';
import { ClassScopeSelect } from '@/components/panel/class-scope-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Segmented, Select } from '@/components/user/form';
import {
    Chip,
    dateRange,
    EmptyState,
    OsisBadge,
    Panel,
} from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { update as updateAccount } from '@/routes/panel/accounts';
import {
    destroy as destroyClass,
    importMethod as importClasses,
    store as storeClass,
    template as classTemplate,
    update as updateClass,
} from '@/routes/panel/classes';
import {
    store as storePerson,
    update as updatePerson,
} from '@/routes/panel/people';
import { index as promotions } from '@/routes/panel/promotions';
import { accounts, index } from '@/routes/panel/students';
import {
    activate,
    destroy as destroyYear,
    store as storeYear,
    update as updateYear,
} from '@/routes/panel/years';

type Student = {
    user_id: number;
    nisn: string;
    name: string;
    gender: 'L' | 'P' | null;
    nis: string | null;
    birth_place: string | null;
    birth_date: string | null;
    religion: string | null;
    address: string | null;
    class_id: number | null;
    class: string | null;
    status: 'aktif' | 'lulus' | 'pindah' | 'keluar';
    is_osis: boolean;
    device_limit: number;
    has_initial_password: boolean;
    devices: AccountDevice[];
};

type SchoolClass = {
    id: number;
    name: string;
    grade: 10 | 11 | 12;
    homeroom_teacher_id: number | null;
    homeroom: string | null;
    students_count: number;
};

type Props = {
    students: Paginated<Student>;
    filters: { q: string | null; kelas: string | null };
    year: { id: number; name: string } | null;
    years: {
        id: number;
        name: string;
        is_active: boolean;
        starts_on: string;
        ends_on: string;
        usage: string | null;
    }[];
    classes: SchoolClass[];
    teachers: { id: number; name: string }[];
    canManageClasses: boolean;
    importColumns: ImportColumn[];
    religions: string[];
};

/** Membuka dialog impor; kelas tujuan terisi bila dibuka dari baris kelas. */
type OpenImport = (classId: number | null) => void;

const STATUS: Record<
    Student['status'],
    [string, 'hadir' | 'perhatian' | 'keterangan']
> = {
    aktif: ['Aktif', 'hadir'],
    lulus: ['Lulus', 'keterangan'],
    pindah: ['Pindah', 'perhatian'],
    keluar: ['Keluar', 'perhatian'],
};

/** Data siswa dan kelas (PA-08, FR-DATA-01 sampai FR-DATA-03). */
export default function Students(props: Props) {
    const [tab, setTab] = useState<'siswa' | 'kelas'>('siswa');
    // undefined = tertutup; null = tanpa kelas; angka = kelas tujuan.
    const [importing, setImporting] = useState<number | null | undefined>();

    return (
        <UserLayout title="Data siswa dan kelas" panel>
            {props.canManageClasses && (
                <div
                    role="tablist"
                    aria-label="Data"
                    className="grid grid-cols-2 gap-1 rounded-md bg-card p-1 shadow-card min-[600px]:max-w-sm"
                >
                    {(
                        [
                            ['siswa', 'Siswa'],
                            ['kelas', 'Kelas'],
                        ] as const
                    ).map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            role="tab"
                            aria-selected={tab === value}
                            onClick={() => setTab(value)}
                            className={cn(
                                'min-h-12 cursor-pointer rounded-sm text-label-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                tab === value
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            )}
            {tab === 'siswa' ? (
                <StudentsTab {...props} onImport={setImporting} />
            ) : (
                <ClassesTab {...props} onImport={setImporting} />
            )}
            <ImportDialog
                key={importing ?? 'none'}
                kind="siswa"
                columns={props.importColumns}
                classes={props.classes}
                classId={importing ?? null}
                open={importing !== undefined}
                onClose={() => setImporting(undefined)}
            />
            <CredentialsDialog />
        </UserLayout>
    );
}

/** Unduh daftar username dan sandi awal, mis. untuk dibagikan wali kelas. */
function AccountsDialog({
    classes,
    open,
    onClose,
}: {
    classes: SchoolClass[];
    open: boolean;
    onClose: () => void;
}) {
    const [scope, setScope] = useState('semua');

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <DialogTitle>Unduh akun siswa</DialogTitle>
                <DialogDescription>
                    Satu file Excel berisi username dan sandi awal, satu lembar
                    per kelas. Siswa yang sudah mengganti sandinya ditulis
                    &quot;Sudah diganti&quot;.
                </DialogDescription>
                <Field id="account_scope" label="Kelas">
                    <ClassScopeSelect
                        id="account_scope"
                        classes={classes}
                        value={scope}
                        onChange={(event) => setScope(event.target.value)}
                    />
                </Field>
                <p className="rounded-md bg-status-perhatian px-3 py-2 text-sm font-medium text-on-status-perhatian">
                    Siapa pun yang memegang file ini bisa masuk ke akun siswa.
                    Bagikan hanya ke wali kelasnya, lalu hapus. Setiap unduhan
                    tercatat di Riwayat aktivitas.
                </p>
                <Button asChild>
                    <a
                        href={accounts.url({ query: { cakupan: scope } })}
                        onClick={onClose}
                    >
                        <Icon name="download" />
                        Unduh Excel
                    </a>
                </Button>
            </DialogContent>
        </Dialog>
    );
}

function StudentsTab({
    students,
    filters,
    classes,
    canManageClasses,
    onImport,
}: Props & { onImport: OpenImport }) {
    const [editing, setEditing] = useState<Student | null>(null);
    const [adding, setAdding] = useState(false);
    const [downloading, setDownloading] = useState(false);
    const go = useCallback(
        (changes: Partial<Record<'q' | 'kelas', string | number | null>>) =>
            router.get(
                index.url(),
                Object.fromEntries(
                    Object.entries({ ...filters, ...changes }).filter(
                        ([, value]) => value,
                    ),
                ),
                { preserveState: true, replace: true },
            ),
        [filters],
    );

    return (
        <>
            <Panel>
                {/* Cari, saring, unduh templat, impor, dan tambah dalam satu baris bila muat. */}
                <div className="flex flex-col gap-3 min-[840px]:flex-row min-[840px]:flex-wrap min-[840px]:items-center">
                    <div className="flex min-w-0 flex-col gap-3 min-[600px]:flex-row min-[840px]:min-w-[24rem] min-[840px]:flex-1">
                        <SearchInput
                            value={filters.q ?? ''}
                            placeholder="Cari NISN atau nama siswa"
                            onSearch={(q) => go({ q })}
                        />
                        <Select
                            aria-label="Saring kelas"
                            value={filters.kelas ?? ''}
                            onChange={(event) =>
                                go({ kelas: event.target.value })
                            }
                            className="min-[600px]:w-48"
                        >
                            <option value="">Semua kelas</option>
                            <option value="osis">Pengurus OSIS</option>
                            {classes.map((schoolClass) => (
                                <option
                                    key={schoolClass.id}
                                    value={schoolClass.id}
                                >
                                    {schoolClass.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <Toolbar>
                        <TemplateButton kind="siswa" />
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                onImport(Number(filters.kelas) || null)
                            }
                        >
                            <Icon name="upload_file" />
                            Impor Excel
                        </Button>
                        {canManageClasses && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setDownloading(true)}
                            >
                                <Icon name="download" />
                                Unduh akun
                            </Button>
                        )}
                        {canManageClasses && (
                            <Button asChild variant="outline">
                                <Link href={promotions.url()}>
                                    <Icon name="school" />
                                    Kenaikan kelas
                                </Link>
                            </Button>
                        )}
                        <Button type="button" onClick={() => setAdding(true)}>
                            <Icon name="add" />
                            Tambah siswa
                        </Button>
                    </Toolbar>
                </div>
            </Panel>

            <AccountsDialog
                classes={classes}
                open={downloading}
                onClose={() => setDownloading(false)}
            />

            {students.total === 0 ? (
                <EmptyState
                    figure="siswa"
                    title={
                        filters.q || filters.kelas
                            ? 'Siswa tidak ditemukan'
                            : 'Belum ada data siswa'
                    }
                    description={
                        filters.kelas === 'osis' && !filters.q
                            ? 'Pilih pengurus OSIS lewat tombol ubah di data siswa.'
                            : filters.q || filters.kelas
                              ? 'Coba kata kunci atau kelas lain.'
                              : 'Tambahkan siswa satu per satu atau impor dari Excel.'
                    }
                />
            ) : (
                <>
                    <ul className="flex flex-col gap-2 min-[600px]:hidden">
                        {students.data.map((student) => (
                            <li
                                key={student.user_id}
                                className="flex items-center gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-label-lg">
                                        {student.name}
                                    </p>
                                    <p className="truncate text-sm font-medium text-muted-foreground">
                                        {student.nisn} ·{' '}
                                        {student.class ?? 'Belum ada kelas'}
                                    </p>
                                    <div className="mt-2 flex items-center gap-2">
                                        <Chip
                                            tone={STATUS[student.status][1]}
                                            icon={
                                                student.status === 'aktif'
                                                    ? 'check_circle'
                                                    : 'schedule'
                                            }
                                            label={STATUS[student.status][0]}
                                        />
                                        {student.is_osis && <OsisBadge />}
                                    </div>
                                </div>
                                <EditButton
                                    label={`Ubah ${student.name}`}
                                    onClick={() => setEditing(student)}
                                />
                            </li>
                        ))}
                        <li className="overflow-hidden rounded-lg border border-border bg-card shadow-card">
                            <Pagination page={students} noun="siswa" />
                        </li>
                    </ul>
                    <Table
                        className="hidden min-[600px]:block"
                        head={
                            <tr>
                                <th className={TH}>NISN</th>
                                <th className={TH}>Nama</th>
                                <th
                                    className={cn(
                                        TH,
                                        'hidden min-[840px]:table-cell',
                                    )}
                                >
                                    Jenis kelamin
                                </th>
                                <th className={TH}>Kelas</th>
                                <th className={TH}>Status</th>
                                <th className={cn(TH, 'text-right')}>
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        }
                        footer={<Pagination page={students} noun="siswa" />}
                    >
                        {students.data.map((student) => (
                            <tr key={student.user_id}>
                                <td className={cn(TD, 'tabular-nums')}>
                                    {student.nisn}
                                </td>
                                <td className={cn(TD, 'text-base font-medium')}>
                                    <span className="inline-flex flex-wrap items-center gap-x-2">
                                        {student.name}
                                        {student.is_osis && <OsisBadge />}
                                    </span>
                                </td>
                                <td
                                    className={cn(
                                        TD,
                                        'hidden text-muted-foreground min-[840px]:table-cell',
                                    )}
                                >
                                    {student.gender === 'P'
                                        ? 'Perempuan'
                                        : student.gender === 'L'
                                          ? 'Laki-laki'
                                          : '-'}
                                </td>
                                <td className={TD}>{student.class ?? '-'}</td>
                                <td className={TD}>
                                    <Chip
                                        tone={STATUS[student.status][1]}
                                        icon={
                                            student.status === 'aktif'
                                                ? 'check_circle'
                                                : 'schedule'
                                        }
                                        label={STATUS[student.status][0]}
                                    />
                                </td>
                                <td className={cn(TD, 'py-1 text-right')}>
                                    <EditButton
                                        label={`Ubah ${student.name}`}
                                        onClick={() => setEditing(student)}
                                    />
                                </td>
                            </tr>
                        ))}
                    </Table>
                </>
            )}

            <Dialog open={adding} onOpenChange={setAdding}>
                <DialogContent>
                    <DialogTitle>Tambah siswa</DialogTitle>
                    <DialogDescription>
                        NISN menjadi username untuk masuk.
                    </DialogDescription>
                    <Form
                        {...storePerson.form('siswa')}
                        onSuccess={() => setAdding(false)}
                        className="flex flex-col gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Field
                                    id="identifier"
                                    label="NISN"
                                    error={errors.identifier}
                                >
                                    <Input
                                        id="identifier"
                                        name="identifier"
                                        inputMode="numeric"
                                        maxLength={20}
                                        required
                                    />
                                </Field>
                                <StudentFields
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
                    <DialogTitle>Ubah data siswa</DialogTitle>
                    <DialogDescription>NISN {editing?.nisn}</DialogDescription>
                    {editing && (
                        <>
                            <EditStudent
                                student={editing}
                                classes={classes}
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
                                formId="edit-student"
                                onDeleted={() => setEditing(null)}
                            />
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

function StudentFields({
    classes,
    errors,
    student,
}: {
    classes: SchoolClass[];
    errors: Record<string, string | undefined>;
    student?: Student;
}) {
    const [gender, setGender] = useState<'L' | 'P'>(student?.gender ?? 'L');
    const { religions } = usePage<{ religions: string[] }>().props;
    const text = (
        id: keyof Student,
        label: string,
        placeholder?: string,
        maxLength = 100,
    ) => (
        <Field id={id} label={label} error={errors[id]}>
            <Input
                id={id}
                name={id}
                defaultValue={(student?.[id] as string | null) ?? ''}
                maxLength={maxLength}
                placeholder={placeholder}
            />
        </Field>
    );

    return (
        <>
            <Field id="name" label="Nama lengkap" error={errors.name}>
                <Input
                    id="name"
                    name="name"
                    defaultValue={student?.name}
                    maxLength={150}
                    required
                />
            </Field>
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
            <Field
                id="school_class_id"
                label="Kelas"
                error={errors.school_class_id}
            >
                <Select
                    id="school_class_id"
                    name="school_class_id"
                    defaultValue={student?.class_id ?? ''}
                >
                    <option value="">Belum ada kelas</option>
                    {classes.map((schoolClass) => (
                        <option key={schoolClass.id} value={schoolClass.id}>
                            {schoolClass.name}
                        </option>
                    ))}
                </Select>
            </Field>
            <fieldset className="flex flex-col gap-4 border-t pt-4">
                <legend className="text-label-md">
                    Biodata kartu pelajar (opsional)
                </legend>
                {text('nis', 'NIS', 'Contoh: 2024001', 30)}
                <div className="grid gap-4 min-[480px]:grid-cols-2">
                    {text('birth_place', 'Tempat lahir', 'Contoh: Masamba')}
                    <Field
                        id="birth_date"
                        label="Tanggal lahir"
                        error={errors.birth_date}
                    >
                        <Input
                            id="birth_date"
                            name="birth_date"
                            type="date"
                            defaultValue={student?.birth_date ?? ''}
                            min="1940-01-01"
                        />
                    </Field>
                </div>
                <Field id="religion" label="Agama" error={errors.religion}>
                    <Select
                        id="religion"
                        name="religion"
                        defaultValue={student?.religion ?? ''}
                    >
                        <option value="">Belum diisi</option>
                        {religions.map((religion) => (
                            <option key={religion} value={religion}>
                                {religion}
                            </option>
                        ))}
                    </Select>
                </Field>
                {text(
                    'address',
                    'Alamat lengkap',
                    'Contoh: Jl. Poros Masamba, Desa Baloli, Kec. Masamba, Kab. Luwu Utara',
                    255,
                )}
                <p className="text-sm font-medium text-muted-foreground">
                    Pisahkan dengan koma dan tulis "Kec." di depan kecamatan.
                    Kartu pelajar hanya menampilkan sampai kecamatan.
                </p>
            </fieldset>
        </>
    );
}

function EditStudent({
    student,
    classes,
    onDone,
}: {
    student: Student;
    classes: SchoolClass[];
    onDone: () => void;
}) {
    const [status, setStatus] = useState(student.status);
    const [osis, setOsis] = useState<'1' | '0'>(student.is_osis ? '1' : '0');

    return (
        <Form
            {...updatePerson.form(student.user_id)}
            id="edit-student"
            options={{ preserveScroll: true }}
            onSuccess={() =>
                status === student.status
                    ? onDone()
                    : router.put(
                          updateAccount.url(student.user_id),
                          { student_status: status },
                          { preserveScroll: true, onSuccess: onDone },
                      )
            }
            className="flex flex-col gap-4"
        >
            {({ errors }) => (
                <>
                    <Field id="nisn" label="NISN" error={errors.identifier}>
                        <Input
                            id="nisn"
                            name="identifier"
                            defaultValue={student.nisn}
                            inputMode="numeric"
                            maxLength={20}
                            required
                        />
                        <p className="text-sm font-medium text-muted-foreground">
                            NISN juga username masuk; mengubahnya mengubah
                            username siswa.
                        </p>
                    </Field>
                    <StudentFields
                        classes={classes}
                        errors={errors}
                        student={student}
                    />
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">
                            Pengurus OSIS
                        </span>
                        <Segmented
                            name="is_osis"
                            value={osis}
                            onChange={setOsis}
                            columns={2}
                            options={[
                                ['0', 'Tidak'],
                                ['1', 'Ya'],
                            ]}
                        />
                        <p className="text-sm font-medium text-muted-foreground">
                            Bisa membuat pengumuman untuk semua, jenjang, atau
                            kelas.
                        </p>
                        <InputError message={errors.is_osis} />
                    </div>
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">
                            Status
                        </span>
                        <Segmented
                            name="status_view"
                            value={status}
                            onChange={setStatus}
                            columns={4}
                            options={[
                                ['aktif', 'Aktif'],
                                ['lulus', 'Lulus'],
                                ['pindah', 'Pindah'],
                                ['keluar', 'Keluar'],
                            ]}
                        />
                        <p className="text-sm font-medium text-muted-foreground">
                            Siswa lulus, pindah, atau keluar tidak bisa masuk
                            lagi, tetapi riwayatnya tetap tersimpan.
                        </p>
                    </div>
                </>
            )}
        </Form>
    );
}

function ClassesTab({
    year,
    years,
    classes,
    teachers,
    onImport,
}: Props & { onImport: OpenImport }) {
    const [editing, setEditing] = useState<SchoolClass | 'new' | null>(null);
    const [addingYear, setAddingYear] = useState(false);
    const [editingYear, setEditingYear] = useState<
        Props['years'][number] | null
    >(null);
    const [removingYear, setRemovingYear] = useState<
        Props['years'][number] | null
    >(null);
    const [activating, setActivating] = useState<Props['years'][number] | null>(
        null,
    );
    const [removing, setRemoving] = useState<SchoolClass | null>(null);
    const [importingClasses, setImportingClasses] = useState(false);

    return (
        <>
            <Panel>
                <div className="flex flex-col gap-3 min-[840px]:flex-row min-[840px]:items-end">
                    <div className="grid flex-1 gap-2">
                        <Label htmlFor="year">Tahun ajaran aktif</Label>
                        <Select
                            id="year"
                            value={year?.id ?? ''}
                            onChange={(event) =>
                                setActivating(
                                    years.find(
                                        (item) =>
                                            item.id ===
                                            Number(event.target.value),
                                    ) ?? null,
                                )
                            }
                        >
                            {!year && (
                                <option value="">
                                    Belum ada tahun ajaran aktif
                                </option>
                            )}
                            {years.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <Toolbar>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setAddingYear(true)}
                        >
                            <Icon name="event" />
                            Tahun ajaran
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={!year}
                            onClick={() => setImportingClasses(true)}
                        >
                            <Icon name="upload_file" />
                            Impor kelas
                        </Button>
                        <Button
                            type="button"
                            disabled={!year}
                            onClick={() => setEditing('new')}
                        >
                            <Icon name="add" />
                            Tambah kelas
                        </Button>
                    </Toolbar>
                </div>
            </Panel>

            {classes.length === 0 ? (
                <EmptyState
                    figure="siswa"
                    title="Belum ada kelas"
                    description={
                        year
                            ? `Tambahkan kelas untuk tahun ajaran ${year.name}.`
                            : 'Tambahkan dan aktifkan tahun ajaran terlebih dahulu.'
                    }
                />
            ) : (
                <Table
                    head={
                        <tr>
                            <th className={TH}>Kelas</th>
                            <th
                                className={cn(
                                    TH,
                                    'hidden min-[600px]:table-cell',
                                )}
                            >
                                Tingkat
                            </th>
                            <th className={TH}>Wali kelas</th>
                            <th className={cn(TH, 'text-right')}>Siswa</th>
                            <th className={cn(TH, 'text-right')}>
                                <span className="sr-only">Aksi</span>
                            </th>
                        </tr>
                    }
                >
                    {classes.map((schoolClass) => (
                        <tr key={schoolClass.id}>
                            <td className={cn(TD, 'text-base font-medium')}>
                                {schoolClass.name}
                            </td>
                            <td
                                className={cn(
                                    TD,
                                    'hidden min-[600px]:table-cell',
                                )}
                            >
                                {schoolClass.grade}
                            </td>
                            <td className={TD}>
                                {schoolClass.homeroom ?? '-'}
                            </td>
                            <td className={cn(TD, 'text-right tabular-nums')}>
                                {schoolClass.students_count}
                            </td>
                            <td className={cn(TD, 'py-1 text-right')}>
                                <div className="-mr-2 flex items-center justify-end min-[840px]:mr-0 min-[840px]:gap-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="min-w-12 px-0 text-primary min-[840px]:px-4"
                                        aria-label={`Impor siswa kelas ${schoolClass.name}`}
                                        onClick={() => onImport(schoolClass.id)}
                                    >
                                        <Icon name="upload_file" />
                                        <span className="hidden min-[840px]:inline">
                                            Impor siswa
                                        </span>
                                    </Button>
                                    <EditButton
                                        label={`Ubah kelas ${schoolClass.name}`}
                                        onClick={() => setEditing(schoolClass)}
                                    />
                                    {schoolClass.students_count === 0 && (
                                        <DeleteButton
                                            label={`Hapus kelas ${schoolClass.name}`}
                                            onClick={() =>
                                                setRemoving(schoolClass)
                                            }
                                        />
                                    )}
                                </div>
                            </td>
                        </tr>
                    ))}
                </Table>
            )}

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
                    <DialogTitle>
                        {editing === 'new' ? 'Tambah kelas' : 'Ubah kelas'}
                    </DialogTitle>
                    <DialogDescription>
                        Tahun ajaran {year?.name}
                    </DialogDescription>
                    {editing && (
                        <ClassForm
                            schoolClass={editing === 'new' ? null : editing}
                            teachers={teachers}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={addingYear}
                onOpenChange={(open) => {
                    setAddingYear(open);
                    setEditingYear(null);
                }}
            >
                <DialogContent>
                    <DialogTitle>Tahun ajaran</DialogTitle>
                    <DialogDescription>
                        Tahun ajaran yang salah dibuat bisa dihapus selama belum
                        dipakai siswa, jurnal, pengumuman kelas, atau kenaikan
                        kelas. Kelas kosong dan jadwalnya ikut terhapus.
                    </DialogDescription>
                    {years.length > 0 && (
                        <ul className="flex flex-col divide-y divide-border rounded-md border border-border">
                            {years.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex min-h-14 items-center gap-3 py-1 pr-1 pl-4"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="text-base font-medium">
                                            {item.name}
                                        </p>
                                        <p className="text-sm font-medium text-muted-foreground">
                                            {dateRange(
                                                item.starts_on,
                                                item.ends_on,
                                            )}
                                        </p>
                                        {item.usage && (
                                            <p className="text-sm font-medium text-muted-foreground">
                                                Tidak bisa dihapus: {item.usage}
                                            </p>
                                        )}
                                    </div>
                                    {item.is_active && (
                                        <Chip tone="hadir" label="Aktif" />
                                    )}
                                    <EditButton
                                        label={`Ubah tahun ajaran ${item.name}`}
                                        onClick={() => setEditingYear(item)}
                                    />
                                    {!item.usage && (
                                        <DeleteButton
                                            label={`Hapus tahun ajaran ${item.name}`}
                                            onClick={() =>
                                                setRemovingYear(item)
                                            }
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    <h3 className="text-label-lg">
                        {editingYear
                            ? `Ubah tahun ajaran ${editingYear.name}`
                            : 'Tambah tahun ajaran'}
                    </h3>
                    {!editingYear && (
                        <p className="-mt-2 text-sm font-medium text-muted-foreground">
                            Tahun ajaran baru belum aktif sampai dipilih di
                            daftar tahun ajaran aktif.
                        </p>
                    )}
                    <Form
                        key={editingYear?.id ?? 'baru'}
                        {...(editingYear
                            ? updateYear.form(editingYear.id)
                            : storeYear.form())}
                        options={{ preserveScroll: true }}
                        onSuccess={() => {
                            setAddingYear(false);
                            setEditingYear(null);
                        }}
                        className="flex flex-col gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Field
                                    id="year-name"
                                    label="Nama"
                                    error={errors.name}
                                >
                                    <Input
                                        id="year-name"
                                        name="name"
                                        placeholder="2027/2028"
                                        defaultValue={editingYear?.name}
                                        maxLength={50}
                                        required
                                    />
                                </Field>
                                <div className="grid grid-cols-2 gap-3">
                                    <Field
                                        id="starts_on"
                                        label="Mulai"
                                        error={errors.starts_on}
                                    >
                                        <Input
                                            id="starts_on"
                                            name="starts_on"
                                            defaultValue={
                                                editingYear?.starts_on
                                            }
                                            type="date"
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="ends_on"
                                        label="Selesai"
                                        error={errors.ends_on}
                                    >
                                        <Input
                                            id="ends_on"
                                            name="ends_on"
                                            defaultValue={editingYear?.ends_on}
                                            type="date"
                                            required
                                        />
                                    </Field>
                                </div>
                                {editingYear ? (
                                    <FormActions
                                        processing={processing}
                                        onCancel={() => setEditingYear(null)}
                                    />
                                ) : (
                                    <Button disabled={processing}>
                                        {processing && <Spinner />}
                                        Simpan
                                    </Button>
                                )}
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={activating !== null}
                title={`Aktifkan tahun ajaran ${activating?.name ?? ''}?`}
                description="Kelas, jadwal, dan wali kelas yang dipakai aplikasi langsung berganti ke tahun ajaran ini. Siswa tidak ikut pindah; untuk itu pakai Kenaikan kelas."
                confirm="Aktifkan"
                onCancel={() => setActivating(null)}
                onConfirm={() =>
                    activating &&
                    router.put(
                        activate.url(activating.id),
                        {},
                        {
                            preserveScroll: true,
                            onFinish: () => setActivating(null),
                        },
                    )
                }
            />

            <ConfirmDialog
                open={removing !== null}
                title={`Hapus kelas ${removing?.name ?? ''}?`}
                description="Jadwal pelajaran kelas ini ikut terhapus dan wali kelasnya dilepas."
                confirm="Hapus"
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() =>
                    removing &&
                    router.delete(destroyClass.url(removing.id), {
                        preserveScroll: true,
                        onFinish: () => setRemoving(null),
                    })
                }
            />

            <ConfirmDialog
                open={removingYear !== null}
                title={`Hapus tahun ajaran ${removingYear?.name ?? ''}?`}
                description={`Tahun ajaran ${removingYear?.name ?? ''} beserta kelas kosong dan jadwalnya dihapus.${removingYear?.is_active ? ' Tidak ada tahun ajaran aktif sampai Anda memilih yang lain.' : ''}`}
                confirm="Hapus"
                destructive
                onCancel={() => setRemovingYear(null)}
                onConfirm={() =>
                    removingYear &&
                    router.delete(destroyYear.url(removingYear.id), {
                        preserveScroll: true,
                        onFinish: () => setRemovingYear(null),
                    })
                }
            />

            <FileImportDialog
                open={importingClasses}
                onClose={() => setImportingClasses(false)}
                title="Impor kelas"
                description={`Isian sama seperti formulir Tambah kelas: nama kelas, tingkat, dan wali kelas. Kelas masuk ke tahun ajaran ${year?.name ?? 'aktif'}; satu baris salah membatalkan seluruh berkas.`}
                templateUrl={classTemplate.url()}
                templateLabel="Unduh templat kelas"
                form={importClasses.form()}
                fileLabel="Pilih berkas Excel atau CSV"
                accept=".xlsx,.csv"
                hint=".xlsx atau .csv, paling banyak 100 kelas"
            />
        </>
    );
}

function ClassForm({
    schoolClass,
    teachers,
    onDone,
}: {
    schoolClass: SchoolClass | null;
    teachers: Props['teachers'];
    onDone: () => void;
}) {
    const [grade, setGrade] = useState(
        String(schoolClass?.grade ?? 10) as '10' | '11' | '12',
    );

    return (
        <Form
            {...(schoolClass
                ? updateClass.form(schoolClass.id)
                : storeClass.form())}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="flex flex-col gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <Field
                        id="class-name"
                        label="Nama kelas"
                        error={errors.name}
                    >
                        <Input
                            id="class-name"
                            name="name"
                            defaultValue={schoolClass?.name}
                            placeholder="X-1"
                            maxLength={30}
                            required
                        />
                    </Field>
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">
                            Tingkat
                        </span>
                        <Segmented
                            name="grade"
                            value={grade}
                            onChange={setGrade}
                            options={[
                                ['10', 'Kelas 10'],
                                ['11', 'Kelas 11'],
                                ['12', 'Kelas 12'],
                            ]}
                        />
                        <InputError message={errors.grade} />
                    </div>
                    <Field
                        id="homeroom_teacher_id"
                        label="Wali kelas"
                        error={errors.homeroom_teacher_id}
                    >
                        <Select
                            id="homeroom_teacher_id"
                            name="homeroom_teacher_id"
                            defaultValue={
                                schoolClass?.homeroom_teacher_id ?? ''
                            }
                        >
                            <option value="">Belum ditentukan</option>
                            {teachers.map((teacher) => (
                                <option key={teacher.id} value={teacher.id}>
                                    {teacher.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Button disabled={processing}>
                        {processing && <Spinner />}
                        Simpan
                    </Button>
                </>
            )}
        </Form>
    );
}
