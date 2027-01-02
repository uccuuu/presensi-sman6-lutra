<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use Illuminate\Support\Collection;

/** Cakupan unduhan per kelas: "semua", "jenjang-10", atau id satu kelas; hasilnya satu lembar Excel per kelas. */
class ClassScope
{
    /** Cakupan lebih dari satu kelas. */
    public const MANY = 'regex:/^(semua|jenjang-(10|11|12))$/';

    /** Semua cakupan, termasuk satu kelas. */
    public const ANY = 'regex:/^(semua|jenjang-(10|11|12)|\d+)$/';

    /** @return Collection<int, SchoolClass> kelas tahun ajaran ini (bawaan yang aktif), urut jenjang lalu nama (X-2 sebelum X-10) */
    public static function classes(string $scope, ?AcademicYear $year = null): Collection
    {
        return SchoolClass::where('academic_year_id', $year->id ?? AcademicYear::active()->id ?? 0)
            ->when(ctype_digit($scope), fn ($query) => $query->whereKey((int) $scope))
            ->when(str_starts_with($scope, 'jenjang-'), fn ($query) => $query->where('grade', (int) substr($scope, 8)))
            ->get()->toBase()
            ->sort(fn (SchoolClass $a, SchoolClass $b) => $a->grade <=> $b->grade ?: strnatcmp($a->name, $b->name))->values();
    }

    public static function label(string $scope): string
    {
        return $scope === 'semua' ? 'Semua Kelas'
            : 'Kelas '.(['jenjang-10' => 'X', 'jenjang-11' => 'XI', 'jenjang-12' => 'XII'][$scope] ?? SchoolClass::whereKey((int) $scope)->value('name'));
    }

    /** Nama lembar Excel: paling panjang 31 huruf dan tanpa tanda yang dilarang Excel. */
    public static function sheetName(SchoolClass $class): string
    {
        return mb_substr((string) preg_replace('/[\\\\\/?*:\[\]\']/', '-', $class->name), 0, 31);
    }
}
