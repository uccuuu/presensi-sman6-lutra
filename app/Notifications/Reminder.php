<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Pengingat terjadwal dan ringkasan harian untuk wali kelas (Tabel 3.12.1). */
class Reminder extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;

    public function __construct(public string $title, public string $body, public string $url = '/') {}

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }
}
