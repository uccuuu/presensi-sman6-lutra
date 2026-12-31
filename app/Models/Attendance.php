<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property 'foto'|'qr'|null $method swafoto atau kode QR; null untuk catatan dari koreksi
 * @property CarbonImmutable $date
 * @property CarbonImmutable $recorded_at
 */
#[Fillable(['date', 'type', 'recorded_at', 'lat', 'lng', 'accuracy_m', 'distance_to_edge_m', 'photo_path', 'method'])]
class Attendance extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
