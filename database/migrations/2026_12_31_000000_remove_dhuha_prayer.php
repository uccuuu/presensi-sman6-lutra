<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /** Sekolah tidak mengabsen sholat Dhuha: jadwal dan catatan lamanya dihapus agar tidak ikut rekap. */
    public function up(): void
    {
        $records = DB::table('prayer_attendances')->where('type', 'dhuha');
        Storage::disk('local')->delete($records->clone()->whereNotNull('photo_path')->pluck('photo_path')->all());
        $records->delete();
        DB::table('prayer_windows')->where('type', 'dhuha')->delete();
    }
};
