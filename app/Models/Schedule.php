<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable|null $starts_on mulai berlaku; kosong = sejak awal tahun ajaran */
#[Fillable(['school_class_id', 'teacher_id', 'subject_id', 'day', 'period', 'starts_at', 'ends_at', 'starts_on'])]
class Schedule extends Model
{
    /** @param  Builder<self>  $query */
    #[Scope]
    protected function inActiveYear(Builder $query): void
    {
        $query->whereRelation('schoolClass.academicYear', 'is_active', true);
    }

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d'];
    }

    /** Sebelum diganti atau dihapus mulai $from: simpan jam pelajaran ini untuk rekap tanggal-tanggal sebelumnya. */
    public function archive(CarbonInterface $from): void
    {
        self::freeSlot($this->school_class_id, $this->day, $this->period, $from);
        if ($this->starts_on === null || $this->starts_on < $from) {
            PastSchedule::create([...$this->only(['school_class_id', 'teacher_id', 'day', 'period', 'starts_at', 'ends_at']),
                'starts_on' => $this->starts_on?->toDateString(), 'ended_on' => $from->toImmutable()->subDay()->toDateString()]);
        }
    }

    /** Jadwal lama di slot ini berhenti sehari sebelum $from, supaya satu jam tidak dihitung dua kali. */
    public static function freeSlot(int $classId, int $day, int $period, CarbonInterface $from): void
    {
        $slot = fn () => PastSchedule::where('school_class_id', $classId)->where('day', $day)->where('period', $period);
        $slot()->where('starts_on', '>=', $from->toDateString())->delete();
        $slot()->where('ended_on', '>=', $from->toDateString())->update(['ended_on' => $from->toImmutable()->subDay()->toDateString()]);
    }

    /** @return array{starts_at: string|null, ends_at: string|null} jam pelajaran tanpa detik; null bila belum diisi sekolah */
    public function hours(): array
    {
        return ['starts_at' => $this->starts_at ? substr($this->starts_at, 0, 5) : null, 'ends_at' => $this->ends_at ? substr($this->ends_at, 0, 5) : null];
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /** @return BelongsTo<Teacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
