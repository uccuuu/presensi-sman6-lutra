<?php

namespace App\Notifications;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Pengajuan baru untuk penyetuju, dan keputusan untuk pengaju (Tabel 3.12.1). Antre, agar layanan push yang lambat tidak menahan pengirim. */
class LeaveRequestUpdate extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;

    /** Pengajuan yang keburu dibatalkan tidak perlu dikabarkan. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public LeaveRequest $leave, public string $title, public string $body) {}

    /** @return array<string, string> halaman Notifikasi terisi seketika; hanya web push yang antre */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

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
