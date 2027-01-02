<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['day', 'is_active', 'check_in_at', 'check_out_at'])]
class SchoolDay extends Model
{
    /** Jam masuk dan pulangnya dari jam khusus di kalender, bukan jam biasa (lihat SchoolCalendar). */
    public bool $special = false;

    /** Pada jam khusus, sholat yang baru dibuka sesudah siswa pulang tidak diabsen. */
    public function holds(PrayerWindow $window): bool
    {
        return ! $this->special || substr($window->starts_at, 0, 5) < substr($this->check_out_at, 0, 5);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
