<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['attendances', 'prayer_attendances', 'activity_attendances'];

    /** Absen bisa lewat swafoto atau kode QR cetak; kode rahasianya disimpan di pengaturan sekolah. */
    public function up(): void
    {
        Schema::table('school_profile', fn (Blueprint $table) => $table->string('qr_token', 64)->nullable());

        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->enum('method', ['foto', 'qr'])->nullable()->after('recorded_at'));
            // Sebelum ada QR semua absen memakai swafoto; catatan dari koreksi tidak punya waktu rekam.
            DB::table($name)->whereNotNull('recorded_at')->update(['method' => 'foto']);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('method'));
        }
        Schema::table('school_profile', fn (Blueprint $table) => $table->dropColumn('qr_token'));
    }
};
