<?php

namespace App\Notifications;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Notifications\Notification;

/** Pengajuan baru untuk penyetuju, dan keputusan untuk pengaju (Tabel 3.12.1). */
class LeaveRequestUpdate extends Notification
{
    use SendsWebPush;

    public function __construct(public LeaveRequest $leave, public string $title, public string $body) {}

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $homeroom = $this->leave->user->student?->schoolClass?->homeroomTeacher;

        return [
            'title' => $this->title,
            'body' => $this->body,
            'leave_request_id' => $this->leave->id,
            'url' => match (true) {
                $notifiable instanceof User && $this->leave->user->is($notifiable) => '/pengajuan',
                $homeroom !== null => '/kelas/pengajuan',
                default => '/panel/persetujuan',
            },
        ];
    }
}
