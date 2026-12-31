<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $date
 * @property int $period
 * @property string $material
 * @property string|null $notes
 */
#[Fillable(['school_class_id', 'subject_id', 'date', 'period', 'material', 'notes'])]
class Journal extends Model
{
    /** Jurnal diisi, diubah, dan dihapus paling lambat sekian hari sesudah mengajar. */
    public const EDITABLE_DAYS = 3;

    /** Tanggal mengajar paling lama yang jurnalnya masih bisa diisi. */
    public static function oldestEditable(): CarbonImmutable
    {
        return CarbonImmutable::today()->subDays(self::EDITABLE_DAYS);
    }

    public function isEditable(): bool
    {
        return $this->date >= self::oldestEditable();
    }

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Teacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /** @return BelongsTo<Teacher, $this> guru yang digantikan, bila jurnal ini ditulis guru pengganti */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'replaces_teacher_id');
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
