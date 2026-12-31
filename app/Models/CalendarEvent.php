<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CarbonImmutable $date
 * @property string $type
 * @property string|null $check_in_at
 * @property string|null $check_out_at
 */
#[Fillable(['date', 'type', 'description', 'check_in_at', 'check_out_at'])]
class CalendarEvent extends Model
{
    private const HOLIDAYS = ['libur', 'cuti_bersama'];

    /** Hari sekolah dengan jam masuk dan pulang sendiri. */
    public const SPECIAL_HOURS = 'jam_khusus';

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    /** Hari tanpa presensi; kokurikuler tetap hari sekolah. */
    public function isHoliday(): bool
    {
        return in_array($this->type, self::HOLIDAYS, true);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function holidays(Builder $query): void
    {
        $query->whereIn('type', self::HOLIDAYS);
    }
}
