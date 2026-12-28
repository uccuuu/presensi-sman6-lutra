<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jadwal sekolah hanya berisi jam ke-n; waktu mulai dan selesai boleh diisi kemudian. */
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->time('starts_at')->nullable()->change();
            $table->time('ends_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->time('starts_at')->nullable(false)->change();
            $table->time('ends_at')->nullable(false)->change();
        });
    }
};
