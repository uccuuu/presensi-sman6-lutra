<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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
 */
#[Fillable(['user_id', 'nisn', 'nis', 'gender', 'birth_place', 'birth_date', 'religion', 'address', 'school_class_id', 'status'])]
class Student extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    /**
     * Presensi sholat hanya untuk siswa beragama Islam; agama yang belum diisi tetap ikut agar tidak ada yang terlewat.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function praying(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('religion')->orWhere('religion', 'Islam'));
    }

    public function prays(): bool
    {
        return in_array($this->religion, [null, 'Islam'], true);
    }

    /**
     * Jenis sholat yang diabsen siswa ini pada tanggal itu: siswa laki-laki sholat Jumat sebagai ganti Dzuhur (FR-PRAY-02).
     *
     * @return list<string>
     */
    public function prayersOn(CarbonInterface $date): array
    {
        return $this->prays() ? [$date->isFriday() && $this->gender === 'L' ? 'jumat' : 'dzuhur', 'ashar'] : [];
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
