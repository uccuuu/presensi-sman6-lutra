<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pemetaan satu kelas lama ke kelas tujuan beserta status konfirmasi wali kelasnya.
 *
 * @property int $promotion_period_id
 * @property int $school_class_id
 * @property int|null $next_class_id
 * @property int|null $repeat_class_id
 * @property CarbonImmutable|null $submitted_at
 */
#[Fillable(['school_class_id', 'next_class_id', 'repeat_class_id'])]
class PromotionClass extends Model
{
    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    /** @return BelongsTo<PromotionPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(PromotionPeriod::class, 'promotion_period_id');
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function nextClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'next_class_id');
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function repeatClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'repeat_class_id');
    }

    /** @return HasMany<PromotionDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(PromotionDecision::class);
    }
}
