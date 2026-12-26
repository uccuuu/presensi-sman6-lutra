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
 * Akun admin dan kepala sekolah (PA-18, FR-AUTH-06): hanya Super Admin. Reset sandi, reset
 * perangkat, dan aktif atau nonaktif memakai route akun yang sudah ada.
 */
class AdminAccountController extends Controller
{
    private const ROLES = [Role::SuperAdmin, Role::Admin, Role::KepalaSekolah];

    public function index(Request $request): Response
    {
        $this->authorizeSuperAdmin($request);
        $names = array_map(fn (Role $role) => $role->value, self::ROLES);

        return Inertia::render('panel/admins', [
            'users' => User::role($names)->with('roles:id,name')->orderBy('name')->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    // Peran tertinggi yang dikelola halaman ini.
                    'role' => collect($names)->first(fn (string $name) => $user->roles->contains('name', $name)),
                    'two_factor' => $user->two_factor_confirmed_at !== null,
                    'is_active' => (bool) $user->is_active,
                ])
                ->sortBy(fn (array $user) => array_search($user['role'], $names, true))->values(),
        ]);
    }

    public function store(Request $request, CreatePerson $createPerson): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'identifier' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('users', 'username')],
            'role' => ['required', Rule::in([Role::Admin->value, Role::KepalaSekolah->value])],
        ]);

        [$user, $password] = $createPerson(Role::from($data['role']), $data);
        activity('akun')->causedBy($request->user())->performedOn($user)->log("Akun {$data['role']} {$user->name} dibuat");

        Inertia::flash('credentials', ['username' => $user->username, 'password' => $password]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun dibuat.']);

        return back();
    }

    /** Menukar peran admin dan kepala sekolah tanpa menyentuh peran lain (guru, wali kelas). */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        abort_if($user->hasRole(Role::SuperAdmin->value), 403);
        $role = $request->validate(['role' => ['required', Rule::in([Role::Admin->value, Role::KepalaSekolah->value])]])['role'];

        $user->removeRole($role === Role::Admin->value ? Role::KepalaSekolah->value : Role::Admin->value);
        $user->assignRole($role);
        activity('akun')->causedBy($request->user())->performedOn($user)->log("Peran {$user->name} diubah menjadi {$role}");
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Peran diperbarui.']);

        return back();
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasRole(Role::SuperAdmin->value), 403);
    }
}
