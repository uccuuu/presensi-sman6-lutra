<?php

namespace App\Http\Controllers\Panel;

use App\Actions\CreatePerson;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\PeopleSheet;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin mengelola data guru, pegawai, dan siswa beserta akunnya (FR-DATA-01, FR-AUTH-06). */
class PeopleController extends Controller
{
    // Pembina dari luar sekolah hanya punya akun dengan peran pembina (FR-ACT-05).
    private const KINDS = ['guru' => Role::Guru, 'pegawai' => Role::Pegawai, 'siswa' => Role::Siswa, 'pembina' => Role::Pembina];

    /** Kolom biodata siswa yang tampil di kartu pelajar. */
    private const STUDENT_CARD_FIELDS = ['nis', 'birth_place', 'birth_date', 'religion', 'address'];

    /** Data siswa dan kelas (PA-08): siswa per halaman dengan cari dan saring kelas, serta kelas tahun ajaran aktif. */
    public function students(Request $request): Response
    {
        Gate::authorize('manage-accounts');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kelas' => ['nullable', 'regex:/^(\d+|osis)$/'], // id kelas, atau osis untuk pengurus OSIS
        ]);
        $year = AcademicYear::active();
        $search = $filters['q'] ?? null;

        $students = Student::query()
            ->with(['user:id,name,is_active,device_limit,initial_password', 'user.roles:id,name', 'user.devices' => fn ($query) => $query->latest('last_used_at'), 'schoolClass:id,name'])
            ->when($search, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('nisn', 'like', "%{$search}%")->orWhereRelation('user', 'name', 'like', "%{$search}%")))
            ->when($filters['kelas'] ?? null, fn ($query, $class) => $class === 'osis'
                ? $query->whereRelation('user.roles', 'name', Role::Osis->value) : $query->where('school_class_id', $class))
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
                'is_osis' => $student->user?->hasRole(Role::Osis->value) ?? false,
                ...$this->account($student->user),
            ]);

        return Inertia::render('panel/students', [
            'students' => $students,
            'filters' => ['q' => $search, 'kelas' => $filters['kelas'] ?? null],
            'year' => $year?->only('id', 'name'),
            'years' => AcademicYear::orderByDesc('starts_on')->get()
                ->map(fn (AcademicYear $year) => [...$year->only('id', 'name', 'is_active'), 'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString(), 'usage' => $year->usage()]),
            'classes' => $year ? SchoolClass::where('academic_year_id', $year->id)
                ->with('homeroomTeacher.user:id,name')->withCount('students')->orderBy('grade')->orderBy('name')->get()
                ->map(fn (SchoolClass $class) => [
                    'id' => $class->id, 'name' => $class->name, 'grade' => $class->grade,
                    'homeroom_teacher_id' => $class->homeroom_teacher_id,
                    'homeroom' => $class->homeroomTeacher?->user?->name,
                    'students_count' => $class->students_count,
                ]) : [],
            'teachers' => Teacher::options(),
            'canManageClasses' => $request->user()->can('manage-school'),
            'importColumns' => PeopleSheet::columns('siswa'),
            'religions' => PeopleSheet::RELIGIONS,
        ]);
    }

    /** Data guru, pegawai, dan pembina dari luar sekolah (PA-07): per halaman dengan cari username (NIP) atau nama. */
    public function staff(Request $request): Response
    {
        Gate::authorize('manage-accounts');
        $filters = $request->validate([
            'jenis' => ['nullable', Rule::in(['guru', 'pegawai', 'pembina'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $kind = $filters['jenis'] ?? 'guru';
        $search = $filters['q'] ?? null;

        $protected = $this->protectedRoles($request->user());
        $people = (match ($kind) {
            'guru' => User::has('teacher'),
            'pegawai' => User::has('staff'),
            default => User::role(Role::Pembina->value)->doesntHave('teacher')->doesntHave('staff'),
        })
            ->with(['teacher.homeroomClasses' => fn ($query) => $query->inActiveYear(), 'staff', 'roles:id,name', 'devices', 'coachedActivities:id,name,coach_id'])
            ->when($search, fn ($query) => $query->whereAny(['username', 'name'], 'like', "%{$search}%"))
            ->orderBy('name')->paginate(10)->withQueryString()
            ->through(fn (User $user) => [
                'user_id' => $user->id,
                'username' => $user->username,
                'code' => $user->teacher?->code,
                'name' => $user->name,
                'gender' => $user->teacher?->gender,
                'homeroom' => $user->teacher?->homeroomClasses->first()?->only('id', 'name'),
                'position' => $user->teacher->position ?? $user->staff?->position,
                'is_coach' => $user->roles->contains('name', Role::Pembina->value),
                'activities' => $user->coachedActivities->pluck('name'),
                'is_active' => $user->is_active,
                // Data dan peran admin hanya diubah Super Admin.
                'editable' => ! $user->hasAnyRole($protected),
                ...$this->account($user),
            ]);

        return Inertia::render('panel/staff', [
            'people' => $people,
            'filters' => ['jenis' => $kind, 'q' => $search],
            'importColumns' => $kind === 'pembina' ? [] : PeopleSheet::columns($kind),
            'classes' => $kind !== 'guru' ? [] : SchoolClass::inActiveYear()->with('homeroomTeacher.user:id,name')->orderBy('grade')->orderBy('name')->get()
                ->map(fn (SchoolClass $class) => ['id' => $class->id, 'name' => $class->name, 'homeroom' => $class->homeroomTeacher?->user?->name]),
        ]);
    }

    public function store(Request $request, string $kind, CreatePerson $createPerson): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $role = self::KINDS[$kind] ?? abort(404);

        $data = $request->validate($this->rules($role));
        [$user, $password] = $createPerson($role, $data);
        $this->applyDuties($user, $data);

        activity('akun')->causedBy($request->user())->performedOn($user)->log('Akun '.(PeopleSheet::LABELS[$kind] ?? $kind)." {$user->name} dibuat");

        return $this->withCredentials($user, $password, 'Akun dibuat.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $this->authorizeTarget($request, $user);
        $role = collect(self::KINDS)->first(fn (Role $role) => $user->hasRole($role->value)) ?? abort(404);

        $data = $request->validate($this->rules($role, $user));
        // NISN dan NIP boleh dikoreksi (salah ketik, honorer yang baru punya NIP); username login ikut berubah.
        $username = $user->username;
        $user->update(['name' => $data['name'], ...(isset($data['identifier']) ? ['username' => strtolower($data['identifier'])] : [])]);
        match ($role) {
            Role::Siswa => $user->student?->update(['nisn' => $data['identifier'], 'gender' => $data['gender'], 'school_class_id' => $data['school_class_id'] ?? null,
                ...Arr::only($data, self::STUDENT_CARD_FIELDS)]),
            Role::Pegawai => $user->staff?->update(['position' => $data['position'] ?? null, ...(isset($data['identifier']) ? ['nip' => $data['identifier']] : [])]),
            Role::Pembina => null,
            default => $user->teacher?->update(['gender' => $data['gender'], 'code' => $data['code'] ?? null, 'position' => $data['position'] ?? null,
                ...(isset($data['identifier']) ? ['nip' => $data['identifier']] : [])]),
        };

        $this->applyDuties($user, $data);

        activity('akun')->causedBy($request->user())->performedOn($user)->withProperties($data)->log("Data {$user->name} diubah");

        return $this->success('Data diperbarui.'.($user->username === $username ? '' : " Username login sekarang {$user->username}."));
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
        ]);

        if (($data['is_active'] ?? false) && ! $user->is_active && $user->hasRole(Role::KepalaSekolah->value)) {
            User::ensureNoActivePrincipal($user);
        }

        // Pengajuan izin siswa menunggu wali kelasnya, jadi kelas tidak boleh dipegang akun yang tidak bisa masuk.
        $homeroom = $user->teacher?->homeroomClasses()->inActiveYear()->value('name');
        if (isset($data['is_active']) && ! $data['is_active'] && $homeroom) {
            throw ValidationException::withMessages(['is_active' => "Guru ini masih wali kelas {$homeroom}. Ganti wali kelasnya dulu."]);
        }

        $user->forceFill(collect($data)->only(['is_active', 'device_limit'])->all())->save();
        if (isset($data['student_status'])) {
            $user->student?->update(['status' => $data['student_status']]);
            if ($data['student_status'] !== 'aktif') {
                $user->removeRole(Role::Osis->value);
            }
            $user->forceFill(['is_active' => $data['student_status'] === 'aktif'])->save();
        }

        activity('akun')->causedBy($request->user())->performedOn($user)->withProperties($data)->log("Akun {$user->name} diubah");

        return $this->success('Akun diperbarui.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        // Kepala sekolah menolong admin yang lupa sandi, sebaliknya admin mereset sandi kepala sekolah; keduanya tercatat.
        $helpsAdmin = $request->user()?->hasRole(Role::KepalaSekolah->value)
            && $user->hasRole(Role::Admin->value) && ! $user->hasRole(Role::SuperAdmin->value);
        if (! $helpsAdmin) {
            Gate::authorize('manage-accounts');
            $this->authorizeTarget($request, $user);
        }

        $role = collect(Role::cases())->first(fn (Role $role) => $user->hasRole($role->value)) ?? Role::Guru;
        [$password, $fields] = CreatePerson::passwordFor($role, $user->name);
        $user->forceFill($fields)->save();
        $user->endSessions();
        $user->unlock();

        activity('akun')->causedBy($request->user())->performedOn($user)->log("Sandi {$user->name} direset");

        return $this->withCredentials($user, $password, 'Sandi direset.');
    }

    public function resetDevices(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $this->authorizeTarget($request, $user);

        $user->devices()->delete();
        $user->endSessions();
        activity('akun')->causedBy($request->user())->performedOn($user)->log("Perangkat {$user->name} direset");

        return $this->success('Perangkat direset. Pengguna dapat login dari perangkat baru.');
    }

    /** Tampilkan lagi sandi awal selama pengguna belum menggantinya; setiap kali dilihat tercatat di riwayat. */
    public function showPassword(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $this->authorizeTarget($request, $user);

        if ($user->initial_password === null) {
            return $this->failure('Pengguna sudah mengganti sandi. Reset sandi untuk membuat sandi awal baru.');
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
        abort_if($user->is($request->user()), 403);

        if ($user->teacher?->homeroomClasses()->exists()) {
            return $this->failure('Guru ini masih wali kelas. Lepaskan dulu sebagai wali kelas di tab Kelas.');
        }
        if ($activities = $user->coachedActivities()->pluck('name')->join(', ')) {
            return $this->failure("Masih pembina {$activities}. Ganti pembinanya dulu di Kelas kegiatan.");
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
            return $this->failure('Akun sudah punya riwayat (presensi, izin, jadwal mengajar, atau jurnal), jadi tidak bisa dihapus. Ubah statusnya menjadi Pindah/Keluar untuk siswa atau Nonaktif untuk guru.');
        }

        activity('akun')->causedBy($request->user())->log("Akun {$user->name} ({$user->username}) dihapus");

        return $this->success('Akun dihapus.');
    }

    /** Cabut akses satu perangkat; perangkat harus milik akun di alamat agar tidak bisa menghapus milik akun lain. */
    public function destroyDevice(Request $request, User $user, int $device): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        $this->authorizeTarget($request, $user);

        $user->devices()->whereKey($device)->firstOrFail()->delete();
        $user->endSessions(); // sesi tidak tercatat per perangkat, jadi semua keluar; perangkat yang tersisa tinggal masuk lagi
        activity('akun')->causedBy($request->user())->performedOn($user)->log("Satu perangkat {$user->name} dihapus");

        return $this->success('Akses perangkat dihapus.');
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
     * Akun Super Admin dan Admin hanya dikelola Super Admin (PA-18), supaya Admin tidak bisa mereset sandi admin lain
     * lalu masuk sebagai dia. Kepala sekolah dikelola Admin; tiap reset sandi dan perangkatnya tercatat di Riwayat aktivitas.
     *
     * @return list<string>
     */
    private function protectedRoles(User $actor): array
    {
        return $actor->hasRole(Role::SuperAdmin->value)
            ? [Role::SuperAdmin->value]
            : [Role::SuperAdmin->value, Role::Admin->value];
    }

    private function authorizeTarget(Request $request, User $user): void
    {
        abort_if($user->hasAnyRole($this->protectedRoles($request->user())), 403);
    }

    /**
     * Tugas tambahan: wali kelas (kelas dan perannya sekaligus) dan pembina kegiatan, serta pengurus OSIS untuk siswa.
     *
     * @param  array<string, mixed>  $data
     */
    private function applyDuties(User $user, array $data): void
    {
        if (array_key_exists('homeroom_class_id', $data)) {
            $user->teacher?->takeHomeroom(SchoolClass::firstWhere('id', $data['homeroom_class_id']));
        }
        if (isset($data['is_coach'])) {
            $data['is_coach'] ? $user->assignRole(Role::Pembina->value) : $user->removeRole(Role::Pembina->value);
        }
        if (isset($data['is_osis']) && (bool) $data['is_osis'] !== $user->hasRole(Role::Osis->value)) {
            $data['is_osis'] ? $user->assignRole(Role::Osis->value) : $user->removeRole(Role::Osis->value);
            activity('akun')->causedBy(request()->user())->performedOn($user)
                ->log($user->name.($data['is_osis'] ? ' dijadikan pengurus OSIS' : ' tidak lagi pengurus OSIS'));
        }
    }

    /** Sandi awal ditampilkan kepada admin untuk diserahkan ke pengguna. */
    private function withCredentials(User $user, string $password, string $message): RedirectResponse
    {
        Inertia::flash('credentials', ['username' => $user->username, 'password' => $password, 'once' => $user->initial_password === null]);

        return $this->success($message);
    }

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
            // NIP/NISN menjadi username; username pembina dari luar sekolah tidak diubah setelah dibuat.
            'identifier' => match (true) {
                $user === null => [...$identifier, Rule::unique('users', 'username')],
                $role === Role::Siswa => ['required', 'string', 'max:20', 'alpha_num',
                    Rule::unique('students', 'nisn')->ignore($user->student?->id), Rule::unique('users', 'username')->ignore($user->id)],
                in_array($role, [Role::Guru, Role::Pegawai], true) => ['sometimes', 'required', 'string', 'max:30', 'alpha_num',
                    Rule::unique($role === Role::Guru ? 'teachers' : 'staff', 'nip')->ignore($role === Role::Guru ? $user->teacher?->id : $user->staff?->id),
                    Rule::unique('users', 'username')->ignore($user->id)],
                default => null,
            },
            'gender' => in_array($role, [Role::Siswa, Role::Guru], true) ? ['required', 'in:L,P'] : null,
            'school_class_id' => $role === Role::Siswa ? ['nullable', 'integer', 'exists:school_classes,id'] : null,
            'position' => match ($role) {
                Role::Guru => ['required', 'string', 'max:100'],
                Role::Pegawai => ['nullable', 'string', 'max:100'],
                default => null,
            },
            'code' => $role === Role::Guru
                ? ['nullable', 'integer', 'between:1,999', Rule::unique('teachers', 'code')->ignore($user?->teacher?->id)] : null,
            'homeroom_class_id' => $role === Role::Guru ? ['sometimes', 'nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($user) {
                $class = SchoolClass::inActiveYear()->firstWhere('id', $value);
                if (! $class || ($class->homeroom_teacher_id && $class->homeroom_teacher_id !== $user?->teacher?->id)) {
                    $fail('Kelas ini sudah punya wali kelas atau bukan kelas tahun ajaran aktif.');
                }
            }] : null,
            'is_osis' => $role === Role::Siswa && $user ? ['sometimes', 'boolean'] : null,
            'is_coach' => in_array($role, [Role::Guru, Role::Pegawai], true) ? ['sometimes', 'boolean', function (string $attribute, mixed $value, Closure $fail) use ($user) {
                $activities = $value ? '' : (string) $user?->coachedActivities()->pluck('name')->join(', ');
                if ($activities !== '') {
                    $fail("Masih pembina {$activities}. Ganti pembinanya dulu di Kelas kegiatan.");
                }
            }] : null,
            // Biodata kartu pelajar: sama dengan kolom templat impor siswa.
            ...($role === Role::Siswa ? [
                'nis' => ['nullable', 'alpha_num', 'max:30', Rule::unique('students', 'nis')->ignore($user?->student?->id)],
                'birth_place' => ['nullable', 'string', 'max:100'],
                'birth_date' => ['nullable', 'date', 'before:today', 'after:1940-01-01'],
                'religion' => ['nullable', Rule::in(PeopleSheet::RELIGIONS)],
                'address' => ['nullable', 'string', 'max:255'],
            ] : []),
        ]);
    }
}
