<?php

namespace App\Http\Middleware;

use App\Models\SchoolProfile;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'vapidPublicKey' => config('webpush.vapid.public_key'),
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'username', 'email', 'avatar']),
                'roles' => $request->user()?->getRoleNames() ?? [],
                // Untuk ilustrasi tokoh sesuai jenis kelamin (FR-UI-01).
                'gender' => fn () => $request->user()?->student->gender ?? $request->user()?->teacher?->gender,
                'prays' => fn () => $request->user()?->student?->prays() ?? false,
            ],
            'school' => [
                'name' => config('school.name'),
                'place' => trim(config('school.district').', '.config('school.city'), ', '),
            ],
            // Tombol Pindai kode QR di layar absen hanya tampil bila sekolah menyalakannya.
            'qrAttendance' => fn () => $request->user() !== null && SchoolProfile::current()->qr_token !== null,
            'unreadNotifications' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
        ];
    }
}
