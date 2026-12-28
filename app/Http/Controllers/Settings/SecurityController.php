<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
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

    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->forceFill(['password' => $request->password, 'initial_password' => null])->save();
        $user->endSessions(keep: $request->session()->getId());

        return $this->success('Kata sandi berhasil diganti.');
    }
}
