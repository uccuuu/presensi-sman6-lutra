<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu periode kenaikan kelas dari tahun ajaran aktif ke tahun ajaran berikutnya (FR-DATA-03).
 *
 * @property int $from_year_id
 * @property int $to_year_id
 * @property CarbonImmutable|null $processed_at
 */
#[Fillable(['from_year_id', 'to_year_id', 'opened_by'])]
class PromotionPeriod extends Model
{
    protected function casts(): array
    {
        return ['processed_at' => 'datetime'];
    }

    /** Periode yang sedang berjalan (belum diproses), paling banyak satu. */
    public static function open(): ?self
    {
        return self::whereNull('processed_at')->latest('id')->first();
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function fromYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'from_year_id');
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function toYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'to_year_id');
    }

    /** @return HasMany<PromotionClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(PromotionClass::class);
    }
}
