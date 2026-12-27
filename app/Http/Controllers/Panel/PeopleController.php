<?php

namespace App\Http\Controllers\Panel;

use App\Actions\CreatePerson;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin mengelola data guru, pegawai, dan siswa beserta akunnya (FR-DATA-01, FR-AUTH-06). */
class PeopleController extends Controller
{
    // Pembina dari luar sekolah hanya punya akun dengan peran pembina (FR-ACT-05).
    private const KINDS = ['guru' => Role::Guru, 'pegawai' => Role::Pegawai, 'siswa' => Role::Siswa, 'pembina' => Role::Pembina];

    /** Data siswa dan kelas (PA-08): siswa per halaman dengan cari dan saring kelas, serta kelas tahun ajaran aktif. */
    public function students(Request $request): Response
    {
        Gate::authorize('manage-accounts');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kelas' => ['nullable', 'integer'],
        ]);
        $year = AcademicYear::where('is_active', true)->first();
        $search = $filters['q'] ?? null;

        $students = Student::query()
            ->with(['user:id,name,is_active,device_limit,initial_password', 'user.devices' => fn ($query) => $query->latest('last_used_at'), 'schoolClass:id,name'])
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('nisn', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($query) => $query->where('name', 'like', "%{$search}%"))))
            ->when($filters['kelas'] ?? null, fn ($query, $class) => $query->where('school_class_id', $class))
            ->orderBy(User::select('name')->whereColumn('users.id', 'students.user_id'))
            ->paginate(10)->withQueryString()
            ->through(fn (Student $student) => [
                'user_id' => $student->user_id,
                'nisn' => $student->nisn,
                'name' => $student->user->name ?? '',
                'gender' => $student->gender,
                ...$student->only(self::STUDENT_CARD_FIELDS),
                'birth_date' => $student->birth_date?->toDateString(),
                'class_id' => $student->school_class_id,
                'class' => $student->schoolClass->name ?? null,
                'status' => $student->status,
                ...$this->account($student->user),
            ]);

        return Inertia::render('panel/students', [
            'students' => $students,
            'filters' => ['q' => $search, 'kelas' => $filters['kelas'] ?? null],
            'year' => $year?->only('id', 'name'),
            'years' => AcademicYear::orderByDesc('starts_on')->get(['id', 'name', 'is_active']),
            'classes' => $year ? SchoolClass::where('academic_year_id', $year->id)
                ->with('homeroomTeacher.user:id,name')->withCount('students')->orderBy('grade')->orderBy('name')->get()
                ->map(fn (SchoolClass $class) => [
                    'id' => $class->id, 'name' => $class->name, 'grade' => $class->grade,
                    'homeroom_teacher_id' => $class->homeroom_teacher_id,
                    'homeroom' => $class->homeroomTeacher?->user?->name,
                    'students_count' => $class->students_count,
                ]) : [],
            'teachers' => Teacher::with('user:id,name')->get()
                ->map(fn (Teacher $teacher) => ['id' => $teacher->id, 'name' => $teacher->user->name ?? ''])
                ->sortBy('name')->values(),
            'canManageClasses' => $request->user()->can('manage-school'),
            'importColumns' => PeopleImportController::columns('siswa'),
            'religions' => PeopleImportController::RELIGIONS,
        ]);
    }

    /** Data guru dan pegawai (PA-07): per halaman dengan cari NIP atau nama. */
    public function staff(Request $request): Response
    {
        Gate::authorize('manage-accounts');
        $filters = $request->validate([
            'jenis' => ['nullable', Rule::in(['guru', 'pegawai'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $kind = $filters['jenis'] ?? 'guru';
        $search = $filters['q'] ?? null;
        $model = $kind === 'guru' ? Teacher::class : Staff::class;
        $table = $kind === 'guru' ? 'teachers' : 'staff';

        $protected = $this->protectedRoles($request->user());
        $people = $model::query()
            ->with('user:id,name,is_active,device_limit,initial_password', 'user.roles:id,name', 'user.devices')
            ->when($kind === 'guru', fn ($query) => $query->with(['homeroomClasses' => fn ($query) => $query
                ->whereHas('academicYear', fn ($year) => $year->where('is_active', true))]))
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('nip', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($query) => $query->where('name', 'like', "%{$search}%"))))
            ->orderBy(User::select('name')->whereColumn('users.id', "{$table}.user_id"))
            ->paginate(10)->withQueryString()
            ->through(fn (Teacher|Staff $person) => [
                'user_id' => $person->user_id,
                'nip' => $person->nip,
                'name' => $person->user->name ?? '',
                'gender' => $person instanceof Teacher ? $person->gender : null,
                'homeroom' => $person instanceof Teacher ? $person->homeroomClasses->pluck('name')->join(', ') : null,
                'position' => $person->position,
                'is_active' => (bool) $person->user?->is_active,
                // Kepala sekolah juga guru, tetapi datanya hanya diubah Super Admin.
                'editable' => ! $person->user?->hasAnyRole($protected),
                ...$this->account($person->user),
            ]);

        return Inertia::render('panel/staff', [
            'people' => $people,
            'filters' => ['jenis' => $kind, 'q' => $search],
            'importColumns' => PeopleImportController::columns($kind),
        ]);
    }

    public function store(Request $request, string $kind, CreatePerson $createPerson): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $role = self::KINDS[$kind] ?? abort(404);

        $data = $request->validate($this->rules($role));
        [$user, $password] = $createPerson($role, $data);

        activity('akun')->causedBy($request->user())->performedOn($user)->log("Akun {$kind} {$user->name} dibuat");

        return $this->withCredentials($user, $password, 'Akun dibuat.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $this->authorizeTarget($request, $user);
        $role = collect(self::KINDS)->first(fn (Role $role) => $user->hasRole($role->value)) ?? abort(404);

        $data = $request->validate($this->rules($role, $user));
        // NISN siswa boleh dikoreksi; username login ikut berubah agar tetap sama dengan NISN.
        $user->update(['name' => $data['name'], ...(isset($data['identifier']) ? ['username' => strtolower($data['identifier'])] : [])]);
        match ($role) {
            Role::Siswa => $user->student?->update(['nisn' => $data['identifier'], 'gender' => $data['gender'], 'school_class_id' => $data['school_class_id'] ?? null,
                ...Arr::only($data, self::STUDENT_CARD_FIELDS)]),
            Role::Pegawai => $user->staff?->update(['position' => $data['position'] ?? null]),
            Role::Pembina => null,
            default => $user->teacher?->update(['gender' => $data['gender'], 'position' => $data['position'] ?? null]),
        };

        activity('akun')->causedBy($request->user())->performedOn($user)->withProperties($data)->log("Data {$user->name} diubah");
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data diperbarui.']);

        return back();
    }

    /** Siswa lulus atau pindah diarsipkan tanpa menghapus riwayat (FR-DATA-03). */
    public function updateAccount(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $this->authorizeTarget($request, $user);

        $data = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'device_limit' => ['sometimes', 'integer', 'between:1,5'],
            'student_status' => ['sometimes', Rule::in(['aktif', 'lulus', 'pindah', 'keluar'])],
            'roles' => ['sometimes', 'array'],
            'roles.*' => [Rule::in($this->assignableRoles($request->user()))],
        ]);

        if (isset($data['roles'])) {
            // Super Admin tidak dapat diberikan atau dicabut lewat panel.
            $keep = $user->hasRole(Role::SuperAdmin->value) ? [Role::SuperAdmin->value] : [];
            $user->syncRoles([...$keep, ...$data['roles']]);
        }

        $user->forceFill(collect($data)->only(['is_active', 'device_limit'])->all())->save();
        if (isset($data['student_status'])) {
            $user->student?->update(['status' => $data['student_status']]);
            $user->forceFill(['is_active' => $data['student_status'] === 'aktif'])->save();
        }

        activity('akun')->causedBy($request->user())->performedOn($user)->withProperties($data)->log("Akun {$user->name} diubah");
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun diperbarui.']);

        return back();
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        abort_if($user->hasRole(Role::SuperAdmin->value), 403);
        $this->authorizeTarget($request, $user);

        $role = collect(Role::cases())->first(fn (Role $role) => $user->hasRole($role->value)) ?? Role::Guru;
        [$password, $fields] = CreatePerson::passwordFor($role, $user->name);
        $user->forceFill($fields)->save();
        $user->endSessions();

        activity('akun')->causedBy($request->user())->performedOn($user)->log("Sandi {$user->name} direset");

        return $this->withCredentials($user, $password, 'Sandi direset.');
    }

    public function resetDevices(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $this->authorizeTarget($request, $user);

        $user->devices()->delete();
        activity('akun')->causedBy($request->user())->performedOn($user)->log("Perangkat {$user->name} direset");
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perangkat direset. Pengguna dapat login dari perangkat baru.']);

        return back();
    }

    /** Tampilkan lagi sandi awal selama pengguna belum menggantinya; setiap kali dilihat tercatat di riwayat. */
    public function showPassword(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        abort_if($user->hasRole(Role::SuperAdmin->value), 403);
        $this->authorizeTarget($request, $user);

        if ($user->initial_password === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Pengguna sudah mengganti sandi. Reset sandi untuk membuat sandi awal baru.']);

            return back();
        }

        activity('akun')->causedBy($request->user())->performedOn($user)->log("Sandi awal {$user->name} dilihat");

        return $this->withCredentials($user, $user->initial_password, 'Sandi awal ditampilkan.');
    }

    /**
     * Hapus akun beserta datanya. Akun yang sudah punya riwayat (presensi, izin, jurnal, keputusan kenaikan)
     * ditolak oleh foreign key, supaya riwayat resmi tidak hilang; untuk itu ubah status menjadi Pindah atau Keluar.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $this->authorizeTarget($request, $user);
        abort_if($user->is($request->user()) || $user->hasRole(Role::SuperAdmin->value), 403);

        if ($user->teacher?->homeroomClasses()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Guru ini masih wali kelas. Lepaskan dulu sebagai wali kelas di tab Kelas.']);

            return back();
        }

        try {
            DB::transaction(function () use ($user) {
                $user->student?->delete();
                $user->teacher?->delete();
                $user->staff?->delete();
                $user->syncRoles([]);
                $user->delete();
            });
        } catch (QueryException) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Akun sudah punya riwayat (presensi, izin, jadwal mengajar, atau jurnal), jadi tidak bisa dihapus. Ubah statusnya menjadi Pindah/Keluar untuk siswa atau Nonaktif untuk guru.']);

            return back();
        }

        activity('akun')->causedBy($request->user())->log("Akun {$user->name} ({$user->username}) dihapus");
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun dihapus.']);

        return back();
    }

    /** Cabut akses satu perangkat; perangkat harus milik akun di alamat agar tidak bisa menghapus milik akun lain. */
    public function destroyDevice(Request $request, User $user, int $device): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $this->authorizeTarget($request, $user);

        $user->devices()->whereKey($device)->firstOrFail()->delete();
        activity('akun')->causedBy($request->user())->performedOn($user)->log("Satu perangkat {$user->name} dihapus");
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akses perangkat dihapus.']);

        return back();
    }

    /**
     * Batas dan daftar perangkat untuk bagian Akun dan perangkat di dialog ubah (pengganti halaman PA-10).
     *
     * @return array{device_limit: int, has_initial_password: bool, devices: array<int, array<string, mixed>>}
     */
    private function account(?User $user): array
    {
        return [
            'device_limit' => $user->device_limit ?? 1,
            'has_initial_password' => $user?->getRawOriginal('initial_password') !== null,
            'devices' => $user ? $user->devices->map(fn ($device) => [
                'id' => $device->id,
                'label' => $device->label,
                'last_used_at' => $device->last_used_at?->toIso8601String(),
            ])->values()->all() : [],
        ];
    }

    /**
     * Akun pimpinan (Super Admin, Admin, Kepala Sekolah) hanya dikelola Super Admin (PA-18).
     * Tanpa ini Admin bisa mereset sandi kepala sekolah lalu masuk sebagai dia, atau mencabut peran admin lain.
     *
     * @return list<string>
     */
    private function protectedRoles(User $actor): array
    {
        return $actor->hasRole(Role::SuperAdmin->value)
            ? [Role::SuperAdmin->value]
            : [Role::SuperAdmin->value, Role::Admin->value, Role::KepalaSekolah->value];
    }

    private function authorizeTarget(Request $request, User $user): void
    {
        abort_if($user->hasAnyRole($this->protectedRoles($request->user())), 403);
    }

    /** @return list<string> */
    private function assignableRoles(User $actor): array
    {
        $roles = [Role::Guru, Role::WaliKelas, Role::Pembina, Role::Pegawai, Role::Siswa];
        if ($actor->hasRole(Role::SuperAdmin->value)) {
            $roles[] = Role::Admin;
            $roles[] = Role::KepalaSekolah;
        }

        return array_map(fn (Role $role) => $role->value, $roles);
    }

    /** Sandi awal ditampilkan kepada admin untuk diserahkan ke pengguna. */
    private function withCredentials(User $user, string $password, string $message): RedirectResponse
    {
        Inertia::flash('credentials', ['username' => $user->username, 'password' => $password, 'must_change' => $user->must_change_password]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /** Kolom biodata siswa yang tampil di kartu pelajar. */
    private const STUDENT_CARD_FIELDS = ['nis', 'birth_place', 'birth_date', 'religion', 'address', 'district', 'regency', 'province'];

    /** @return array<string, mixed> */
    private function rules(Role $role, ?User $user = null): array
    {
        $identifier = match ($role) {
            Role::Siswa => ['required', 'string', 'max:20', 'alpha_num', Rule::unique('students', 'nisn')],
            Role::Pegawai => ['required', 'string', 'max:30', 'alpha_num', Rule::unique('staff', 'nip')],
            Role::Pembina => ['required', 'string', 'max:30', 'alpha_dash'],
            default => ['required', 'string', 'max:30', 'alpha_num', Rule::unique('teachers', 'nip')],
        };

        return array_filter([
            'name' => ['required', 'string', 'max:150'],
            // NIP/NISN menjadi username; hanya NISN siswa yang boleh dikoreksi setelah dibuat.
            'identifier' => match (true) {
                $user === null => [...$identifier, Rule::unique('users', 'username')],
                $role === Role::Siswa => ['required', 'string', 'max:20', 'alpha_num',
                    Rule::unique('students', 'nisn')->ignore($user->student?->id), Rule::unique('users', 'username')->ignore($user->id)],
                default => null,
            },
            'gender' => in_array($role, [Role::Siswa, Role::Guru], true) ? ['required', 'in:L,P'] : null,
            'school_class_id' => $role === Role::Siswa ? ['nullable', 'integer', 'exists:school_classes,id'] : null,
            'position' => in_array($role, [Role::Pegawai, Role::Guru], true) ? ['nullable', 'string', 'max:100'] : null,
            // Biodata kartu pelajar: sama dengan kolom templat impor siswa.
            ...($role === Role::Siswa ? [
                'nis' => ['nullable', 'alpha_num', 'max:30', Rule::unique('students', 'nis')->ignore($user?->student?->id)],
                'birth_place' => ['nullable', 'string', 'max:100'],
                'birth_date' => ['nullable', 'date', 'before:today', 'after:1940-01-01'],
                'religion' => ['nullable', Rule::in(PeopleImportController::RELIGIONS)],
                'address' => ['nullable', 'string', 'max:255'],
                'district' => ['nullable', 'string', 'max:100'],
                'regency' => ['nullable', 'string', 'max:100'],
                'province' => ['nullable', 'string', 'max:100'],
            ] : []),
        ]);
    }
}
