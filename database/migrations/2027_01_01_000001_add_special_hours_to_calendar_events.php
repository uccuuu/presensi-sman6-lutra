<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TYPES = ['libur', 'cuti_bersama', 'kokurikuler'];

    /** Jam khusus: jam masuk dan pulang yang berlaku untuk satu tanggal saja (mis. rapat guru, Ramadan). */
    public function up(): void
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            $table->enum('type', [...self::TYPES, 'jam_khusus'])->change();
            $table->time('check_in_at')->nullable();
            $table->time('check_out_at')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('calendar_events')->where('type', 'jam_khusus')->delete();
        Schema::table('calendar_events', fn (Blueprint $table) => $table->dropColumn(['check_in_at', 'check_out_at']));
        Schema::table('calendar_events', fn (Blueprint $table) => $table->enum('type', self::TYPES)->change());
    }
};
