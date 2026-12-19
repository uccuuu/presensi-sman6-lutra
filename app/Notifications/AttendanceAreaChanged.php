<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

/** Super Admin diberi tahu setiap kali area absensi berubah (FR-AREA-04). */
class AttendanceAreaChanged extends Notification
{
    public function __construct(public User $changedBy, public string $description) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Area absensi diubah',
            'body' => "{$this->description} oleh {$this->changedBy->name}.",
        ];
    }
}
