<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jadwal yang sudah diganti tetap disimpan dengan tanggal berlakunya, supaya rekap KBM periode lama tidak berubah. */
    public function up(): void
    {
        // Kosong = berlaku sejak awal tahun ajaran.
        Schema::table('schedules', fn (Blueprint $table) => $table->date('starts_on')->nullable());
        Schema::create('past_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('day');
            $table->unsignedTinyInteger('period');
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ended_on'); // hari terakhir berlaku
            $table->index(['school_class_id', 'day', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('past_schedules');
        Schema::table('schedules', fn (Blueprint $table) => $table->dropColumn('starts_on'));
    }
};
