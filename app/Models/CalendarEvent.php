<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CarbonImmutable $date
 * @property string $type
 */
#[Fillable(['date', 'type', 'description'])]
class CalendarEvent extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    /** Hari tanpa presensi; kokurikuler tetap hari sekolah. */
    public function isHoliday(): bool
    {
        return in_array($this->type, ['libur', 'cuti_bersama'], true);
    }
}
