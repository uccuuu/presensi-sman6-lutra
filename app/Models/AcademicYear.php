<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /**
     * Alasan tahun ajaran tidak boleh dihapus, atau null bila belum dipakai (salah buat dan boleh dihapus).
     * Kelas kosong dan jadwalnya ikut terhapus; siswa, jurnal, pengumuman kelas, dan kenaikan kelas tidak.
     */
    public function usage(): ?string
    {
        $classes = $this->classes()->select('id');
        $used = array_filter([
            'siswa' => Student::whereIn('school_class_id', $classes)->exists(),
            'jurnal mengajar' => Journal::whereIn('school_class_id', $classes)->exists(),
            'pengumuman kelas' => Announcement::where('target_type', 'kelas')->whereIn('target_id', $classes)->exists(),
            'kenaikan kelas' => PromotionPeriod::where('from_year_id', $this->id)->orWhere('to_year_id', $this->id)->exists(),
        ]);

        return $used ? 'sudah dipakai '.implode(', ', array_keys($used)) : null;
    }

    /** @return HasMany<SchoolClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }
}
