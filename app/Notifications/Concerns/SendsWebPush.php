<?php

namespace App\Notifications\Concerns;

use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Setiap notifikasi tersimpan di halaman Notifikasi (FR-NOTIF-03) dan, bila
 * kunci VAPID terpasang, dikirim sebagai web push ke perangkat yang berlangganan.
 * Kelas pemakai menyediakan toArray() dengan kunci title dan body.
 */
trait SendsWebPush
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return config('webpush.vapid.public_key') ? ['database', WebPushChannel::class] : ['database'];
    }

    public function toWebPush(object $notifiable): WebPushMessage
    {
        $data = $this->toArray($notifiable);

        return (new WebPushMessage)
            ->title((string) $data['title'])
            ->body((string) $data['body'])
            ->icon('/apple-touch-icon.png')
            ->data(['url' => $data['url'] ?? '/notifikasi'])
            ->options(['TTL' => 60 * 60 * 12, 'urgency' => 'normal']);
    }

    /** @return array<string, mixed> */
    abstract public function toArray(object $notifiable): array;
}
