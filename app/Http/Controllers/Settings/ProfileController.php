<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        // Nama tercetak di laporan dan kartu resmi, jadi hanya admin yang boleh mengubahnya
        // (nama pengguna lain diubah admin lewat Data siswa atau Data GTK).
        $canRename = $request->user()->hasAnyRole([Role::Admin->value, Role::SuperAdmin->value]);
        $request->user()->update($canRename ? $request->validated() : $request->safe()->except('name'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Profil tersimpan.']);

        return to_route('profile.edit');
    }
}
