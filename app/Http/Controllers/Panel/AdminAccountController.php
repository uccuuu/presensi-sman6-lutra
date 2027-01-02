<?php

namespace App\Http\Controllers\Panel;

use App\Actions\CreatePerson;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akun pimpinan (PA-18, FR-AUTH-06). Super Admin mengelola admin dan kepala sekolah; Admin hanya membuat
 * satu akun kepala sekolah. Reset sandi, reset perangkat, dan aktif atau nonaktif memakai route akun yang sudah ada.
 */
class AdminAccountController extends Controller
{
    private const ROLES = [Role::SuperAdmin, Role::Admin, Role::KepalaSekolah];

    public function index(Request $request): Response
    {
        // Kepala sekolah hanya melihat akun admin, untuk mereset sandinya.
        $principal = $request->user()?->hasRole(Role::KepalaSekolah->value) && ! $request->user()->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]);
        $super = ! $principal && $this->authorizeManager($request);
        $names = match (true) {
            $principal => [Role::Admin->value],
            $super => array_map(fn (Role $role) => $role->value, self::ROLES),
            default => [Role::KepalaSekolah->value],
        };

        return Inertia::render('panel/admins', [
            'users' => User::role($names)->when($principal, fn ($query) => $query->withoutRole(Role::SuperAdmin->value))->with('roles:id,name')->orderBy('name')->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    // Peran tertinggi yang dikelola halaman ini.
                    'role' => collect($names)->first(fn (string $name) => $user->roles->contains('name', $name)),
                    'is_active' => (bool) $user->is_active,
                ])
                ->sortBy(fn (array $user) => array_search($user['role'], $names, true))->values(),
            'canManageAdmins' => $super,
            'passwordOnly' => $principal,
        ]);
    }

    public function store(Request $request, CreatePerson $createPerson): RedirectResponse
    {
        $super = $this->authorizeManager($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'identifier' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('users', 'username')],
            'role' => ['required', Rule::in($super ? [Role::Admin->value, Role::KepalaSekolah->value] : [Role::KepalaSekolah->value])],
        ]);
        if ($data['role'] === Role::KepalaSekolah->value) {
            User::ensureNoActivePrincipal();
        }

        [$user, $password] = $createPerson(Role::from($data['role']), $data);
        activity('akun')->causedBy($request->user())->performedOn($user)->log("Akun {$data['role']} {$user->name} dibuat");

        Inertia::flash('credentials', ['username' => $user->username, 'password' => $password, 'once' => true]);

        return $this->success('Akun dibuat.');
    }

    /** Nama tercetak di laporan dan surat, sedangkan kepala sekolah tidak bisa mengubah namanya sendiri. */
    public function rename(Request $request, User $user): RedirectResponse
    {
        $super = $this->authorizeManager($request);
        abort_unless($user->hasAnyRole([Role::Admin->value, Role::KepalaSekolah->value])
            && ! $user->hasAnyRole($super ? [Role::SuperAdmin->value] : [Role::SuperAdmin->value, Role::Admin->value]), 403);
        $old = $user->name;
        $user->update($request->validate(['name' => ['required', 'string', 'max:150']]));
        activity('akun')->causedBy($request->user())->performedOn($user)->log("Nama akun {$old} diubah menjadi {$user->name}");

        return $this->success('Nama diperbarui.');
    }

    /** Menukar peran admin dan kepala sekolah tanpa menyentuh peran lain (guru, wali kelas). */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        abort_if($user->hasRole(Role::SuperAdmin->value), 403);
        $role = $request->validate(['role' => ['required', Rule::in([Role::Admin->value, Role::KepalaSekolah->value])]])['role'];
        if ($role === Role::KepalaSekolah->value) {
            User::ensureNoActivePrincipal($user);
        }

        $user->removeRole($role === Role::Admin->value ? Role::KepalaSekolah->value : Role::Admin->value);
        $user->assignRole($role);
        activity('akun')->causedBy($request->user())->performedOn($user)->log("Peran {$user->name} diubah menjadi {$role}");

        return $this->success('Peran diperbarui.');
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasRole(Role::SuperAdmin->value), 403);
    }

    /** Super Admin atau Admin; mengembalikan true bila Super Admin. */
    private function authorizeManager(Request $request): bool
    {
        abort_unless($request->user()?->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]), 403);

        return $request->user()->hasRole(Role::SuperAdmin->value);
    }
}
