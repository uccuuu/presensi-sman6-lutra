<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $date
 * @property string $status
 * @property int|null $late_minutes
 */
#[Fillable(['user_id', 'date', 'status', 'late_minutes', 'missing_check_in', 'missing_check_out', 'source', 'corrected_by', 'correction_reason'])]
class DailyStatus extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'missing_check_in' => 'boolean', 'missing_check_out' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
