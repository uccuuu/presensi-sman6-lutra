<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** @property key-of<self::LABELS> $type */
#[Fillable(['type', 'starts_at', 'ends_at'])]
class PrayerWindow extends Model
{
    /** Sholat yang diabsen di sekolah, urut waktu. */
    public const LABELS = ['dzuhur' => 'Dzuhur', 'jumat' => 'Jumat', 'ashar' => 'Ashar'];
}
