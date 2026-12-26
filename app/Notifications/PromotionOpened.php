<?php

namespace App\Notifications;

use App\Models\SchoolClass;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Notifications\Notification;

/** Wali kelas diminta mengonfirmasi kenaikan kelas siswanya (FR-DATA-03). */
class PromotionOpened extends Notification
{
    use SendsWebPush;

    public function __construct(public SchoolClass $schoolClass, public string $toYear) {}

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Konfirmasi kenaikan kelas',
            'body' => "Tentukan siswa Kelas {$this->schoolClass->name} yang naik, tidak naik, lulus, pindah, atau keluar untuk tahun ajaran {$this->toYear}.",
            'url' => '/kelas/kenaikan',
        ];
    }
}
