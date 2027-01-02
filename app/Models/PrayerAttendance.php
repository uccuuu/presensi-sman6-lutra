<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property 'foto'|'qr'|null $method swafoto atau kode QR; null untuk catatan dari koreksi
 * @property CarbonImmutable $date
 * @property key-of<PrayerWindow::LABELS> $type
 * @property string $status
 * @property CarbonImmutable|null $recorded_at
 */
#[Fillable(['date', 'type', 'status', 'recorded_at', 'lat', 'lng', 'accuracy_m', 'photo_path', 'method'])]
class PrayerAttendance extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
