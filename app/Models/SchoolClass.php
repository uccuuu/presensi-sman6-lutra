<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// "Class" adalah kata kunci PHP, jadi model kelas memakai nama SchoolClass.
#[Fillable(['academic_year_id', 'name', 'grade', 'homeroom_teacher_id'])]
class SchoolClass extends Model
{
    /** @param  Builder<self>  $query */
    #[Scope]
    protected function inActiveYear(Builder $query): void
    {
        $query->whereRelation('academicYear', 'is_active', true);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Teacher, $this> */
    public function homeroomTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'homeroom_teacher_id');
    }

    /**
     * Alasan kelas-kelas ini tidak boleh dihapus, atau null bila semuanya belum dipakai.
     *
     * @param  array<int, int>  $ids
     */
    public static function usageOf(array $ids): ?string
    {
        $used = array_filter([
            'siswa' => Student::whereIn('school_class_id', $ids)->exists(),
            'jurnal mengajar' => Journal::whereIn('school_class_id', $ids)->exists(),
            'pengumuman kelas' => Announcement::where('target_type', 'kelas')->whereIn('target_id', $ids)->exists(),
            'kenaikan kelas' => PromotionClass::where(fn (Builder $query) => $query->whereIn('school_class_id', $ids)
                ->orWhereIn('next_class_id', $ids)->orWhereIn('repeat_class_id', $ids))->exists(),
        ]);

        return $used ? 'sudah dipakai '.implode(', ', array_keys($used)) : null;
    }

    /** Ganti wali kelas; peran wali lama dan wali baru ikut disesuaikan. */
    public function setHomeroom(?Teacher $teacher): void
    {
        $previous = $this->homeroomTeacher;
        $this->homeroomTeacher()->associate($teacher)->save();
        $previous?->syncHomeroomRole();
        $teacher?->syncHomeroomRole();
    }

    /**
     * Siswa kelas ini untuk rekap suatu rentang: yang tercatat di kelas ini dan yang sudah dipindahkan kenaikan kelas.
     * Yang lulus, pindah, atau keluar ikut selama punya catatan presensi di rentang itu.
     *
     * @return Collection<int, User>
     */
    public function membersDuring(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $promoted = PromotionDecision::whereIn('promotion_class_id', PromotionClass::where('school_class_id', $this->id)
            ->whereHas('period', fn (Builder $query) => $query->whereNotNull('processed_at'))->select('id'));

        return User::whereHas('student', fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->where('school_class_id', $this->id)->orWhereIn('id', $promoted->select('student_id'))))
            ->where(fn (Builder $query) => $query->whereRelation('student', 'status', 'aktif')->orWhere(fn (Builder $query) => $query->activeDuring($from, $to)))
            ->with('student')->orderBy('name')->get();
    }

    /** @return HasMany<Student, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /** @return HasMany<Schedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }
}
