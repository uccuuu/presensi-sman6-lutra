<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Ganti kata sandi untuk semua peran. */
class SecurityController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/security', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /** Halaman wajib ganti sandi untuk akun yang memakai sandi sementara. */
    public function change(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return to_route('dashboard');
        }

        return Inertia::render('auth/change-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $wasForced = $user->must_change_password;

        $user->forceFill([
            'password' => $request->password,
            'initial_password' => null,
            'must_change_password' => false,
        ])->save();
        $user->endSessions(keep: $request->session()->getId());

        $response = $this->success('Kata sandi berhasil diganti.');

        return $wasForced ? to_route('dashboard') : $response;
    }
}
