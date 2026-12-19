<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// status, approver_id, dan decided_at sengaja tidak fillable: hanya diubah lewat alur persetujuan.
/**
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string $type
 * @property string $status
 * @property string $reason
 * @property string|null $rejection_reason
 */
#[Fillable(['type', 'starts_on', 'ends_on', 'reason', 'attachment_path'])]
class LeaveRequest extends Model
{
    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
