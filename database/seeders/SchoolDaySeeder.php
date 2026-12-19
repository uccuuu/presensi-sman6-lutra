<?php

namespace Database\Seeders;

use App\Models\SchoolDay;
use Illuminate\Database\Seeder;

class SchoolDaySeeder extends Seeder
{
    /** Senin-Sabtu 07.30-16.15 sesuai dokumen spesifikasi yang disetujui sekolah. */
    public function run(): void
    {
        foreach (range(1, 7) as $day) {
            SchoolDay::updateOrCreate(['day' => $day], [
                'is_active' => $day <= 6,
                'check_in_at' => '07:30',
                'check_out_at' => '16:15',
            ]);
        }
    }
}
