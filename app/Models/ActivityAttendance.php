<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property 'foto'|'qr'|null $method swafoto atau kode QR; null untuk catatan dari koreksi
 * @property CarbonImmutable|null $recorded_at
 * @property string $status
 */
#[Fillable(['student_id', 'status', 'recorded_at', 'lat', 'lng', 'accuracy_m', 'photo_path', 'method'])]
class ActivityAttendance extends Model
{
    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<ActivitySession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(ActivitySession::class, 'activity_session_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
