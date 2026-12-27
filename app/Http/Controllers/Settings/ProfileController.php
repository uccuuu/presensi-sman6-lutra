<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Akun saya di panel: nama dan email pengelola. */
class ProfileController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/profile');
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        // Nama tercetak di laporan dan kartu resmi, jadi hanya admin yang boleh mengubahnya
        // (nama pengguna lain diubah admin lewat Data siswa atau Data GTK).
        $canRename = $request->user()->hasAnyRole([Role::Admin->value, Role::SuperAdmin->value]);
        $request->user()->update($canRename ? $request->validated() : $request->safe()->except('name'));

        return $this->success('Profil tersimpan.');
    }
}
