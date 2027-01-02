<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 */
#[Fillable(['name', 'starts_on', 'ends_on', 'is_active'])]
class AcademicYear extends Model
{
    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_active' => 'boolean'];
    }

    /** Tahun ajaran yang sedang berjalan; paling banyak satu. */
    public static function active(): ?self
    {
        return self::where('is_active', true)->first();
    }

    /** Jadikan satu-satunya tahun ajaran aktif; peran wali kelas ikut kelas di tahun ajaran ini. */
    public function activate(): void
    {
        DB::transaction(function () {
            self::whereKeyNot($this->id)->update(['is_active' => false]);
            $this->update(['is_active' => true]);
            Teacher::with('user')->get()->each->syncHomeroomRole();
        });
    }

    /**
     * Alasan tahun ajaran tidak boleh dihapus, atau null bila belum dipakai (salah buat dan boleh dihapus).
     * Kelas kosong dan jadwalnya ikut terhapus.
     */
    public function usage(): ?string
    {
        if (PromotionPeriod::where('from_year_id', $this->id)->orWhere('to_year_id', $this->id)->exists()) {
            return 'sudah dipakai kenaikan kelas';
        }

        return SchoolClass::usageOf($this->classes()->pluck('id')->all());
    }

    /** @return HasMany<SchoolClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }
}
