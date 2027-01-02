<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Guru pengganti untuk satu kelas pada satu tanggal, dipilih di pengajuan izin guru dan berlaku setelah disetujui admin.
 *
 * @property CarbonImmutable $date
 */
#[Fillable(['date', 'school_class_id', 'teacher_id'])]
class Substitution extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->whereRelation('leaveRequest', 'status', 'disetujui');
    }

    /** @return Collection<int, Schedule> jam pelajaran yang digantikan, menurut jadwal guru yang izin */
    public function lessons(): Collection
    {
        return Schedule::inActiveYear()->where('teacher_id', $this->absentTeacher()->id ?? 0)
            ->where('school_class_id', $this->school_class_id)->where('day', $this->date->isoWeekday())
            ->with('subject:id,name')->orderBy('period')->get()->toBase();
    }

    public function absentTeacher(): ?Teacher
    {
        return $this->leaveRequest?->user?->teacher;
    }

    /**
     * Kelas yang digantikan guru ini pada rentang tanggal, beserta jam yang jurnalnya sudah ia isi.
     *
     * @return Collection<int, array{id: int, date: string, class_id: int, class: string, subject: string, absent: string, periods: list<array{period: int, starts_at: string|null, ends_at: string|null, journal: bool}>}>
     */
    public static function cards(Teacher $teacher, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $written = $teacher->journals()->whereNotNull('replaces_teacher_id')->whereBetween('date', $range)->get();

        return self::query()->approved()->where('teacher_id', $teacher->id)->whereBetween('date', $range)
            ->with(['leaveRequest.user.teacher', 'schoolClass:id,name'])->orderBy('date')->get()->toBase()
            ->map(function (self $row) use ($written) {
                $lessons = $row->lessons();

                return [
                    'id' => $row->id,
                    'date' => $row->date->toDateString(),
                    'class_id' => $row->school_class_id,
                    'class' => $row->schoolClass->name ?? '',
                    'subject' => $lessons->pluck('subject.name')->filter()->unique()->implode(', '),
                    'absent' => $row->leaveRequest->user->name ?? '',
                    'periods' => array_values($lessons->map(fn (Schedule $lesson) => [
                        'period' => $lesson->period,
                        ...$lesson->hours(),
                        'journal' => $written->contains(fn (Journal $journal) => $journal->school_class_id === $row->school_class_id
                            && $journal->date->eq($row->date) && $journal->period === $lesson->period),
                    ])->all()),
                ];
            })->values();
    }

    /** @return BelongsTo<LeaveRequest, $this> */
    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /** @return BelongsTo<Teacher, $this> guru penggantinya */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
