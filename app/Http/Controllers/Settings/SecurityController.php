<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/security', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Show the forced password change page for new accounts.
     */
    public function change(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return to_route('dashboard');
        }

        return Inertia::render('auth/change-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Update the user's password.
     */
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

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kata sandi berhasil diganti.']);

        return $wasForced ? to_route('dashboard') : back();
    }
}
