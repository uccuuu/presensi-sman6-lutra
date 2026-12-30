<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['school_class_id', 'teacher_id', 'subject_id', 'day', 'period', 'starts_at', 'ends_at'])]
class Schedule extends Model
{
    /** @param  Builder<self>  $query */
    #[Scope]
    protected function inActiveYear(Builder $query): void
    {
        $query->whereRelation('schoolClass.academicYear', 'is_active', true);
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
