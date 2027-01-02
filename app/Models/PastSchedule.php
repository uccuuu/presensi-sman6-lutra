<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Jam pelajaran yang sudah diganti atau dihapus dari jadwal, hanya dipakai rekap KBM untuk tanggal berlakunya dulu.
 *
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable $ended_on
 */
#[Fillable(['school_class_id', 'teacher_id', 'day', 'period', 'starts_at', 'ends_at', 'starts_on', 'ended_on'])]
class PastSchedule extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ended_on' => 'date:Y-m-d'];
    }
}
