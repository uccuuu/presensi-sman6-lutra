<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Langganan web push per perangkat (FR-NOTIF-01). */
class PushSubscriptionController extends Controller
{
    /** Chrome, Edge, dan Samsung Internet (Google), Firefox (Mozilla), Safari (Apple), serta Edge di Windows (Microsoft). */
    private const PUSH_SERVICES = '~^https://(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|([a-z0-9-]+\.)*push\.apple\.com|([a-z0-9-]+\.)+notify\.windows\.com)/~';

    public function store(Request $request): Response
    {
        $data = $request->validate([
            // Server mengirim permintaan ke alamat ini, jadi hanya layanan push milik peramban yang diterima (cegah SSRF).
            'endpoint' => ['required', 'max:500', 'regex:'.self::PUSH_SERVICES],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'in:aesgcm,aes128gcm'],
        ]);

        $request->user()?->updatePushSubscription(
            $data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], $data['contentEncoding'] ?? 'aes128gcm',
        );

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $request->validate(['endpoint' => ['required', 'string', 'max:500']]);
        $request->user()?->deletePushSubscription($request->string('endpoint')->toString());

        return response()->noContent();
    }
}
