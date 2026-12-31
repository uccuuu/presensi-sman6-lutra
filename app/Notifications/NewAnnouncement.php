<?php

namespace App\Notifications;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Antre agar pengumuman ke seluruh sekolah tidak menahan permintaan pengirim. */
class NewAnnouncement extends Notification implements ShouldQueue
{
    use Queueable;
    use SendsWebPush;

    private string $sender;

    public function __construct(public Announcement $announcement)
    {
        // Dihitung sekali di sini, bukan di tiap antrean penerima.
        ['name' => $name, 'role' => $role] = $announcement->sender();
        $this->sender = "{$name} ({$role})";
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->announcement->title,
            'body' => "{$this->sender}: ".Str::limit($this->announcement->body, 140),
            'announcement_id' => $this->announcement->id,
            // Halaman pengumuman hanya untuk siswa, guru, dan tenaga kependidikan.
            'url' => $notifiable instanceof User && $notifiable->can('attend') ? '/pengumuman' : null,
        ];
    }
}
