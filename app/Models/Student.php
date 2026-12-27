<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string|null $nis
 * @property string|null $birth_place
 * @property Carbon|null $birth_date
 * @property string|null $religion
 * @property string|null $address
 * @property string|null $district kecamatan
 * @property string|null $regency kabupaten/kota
 * @property string|null $province
 */
#[Fillable(['user_id', 'nisn', 'nis', 'gender', 'birth_place', 'birth_date', 'religion', 'address', 'district', 'regency', 'province', 'school_class_id', 'status'])]
class Student extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Activity, $this> */
    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class, 'activity_members');
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /** @return HasMany<PrayerAttendance, $this> */
    public function prayerAttendances(): HasMany
    {
        return $this->hasMany(PrayerAttendance::class);
    }
}
