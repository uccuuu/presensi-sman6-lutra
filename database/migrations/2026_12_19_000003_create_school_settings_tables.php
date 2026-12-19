<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('day')->unique(); // 1 = Senin ... 7 = Minggu (ISO)
            $table->boolean('is_active')->default(true);
            $table->time('check_in_at');
            $table->time('check_out_at');
            $table->timestamps();
        });

        Schema::create('prayer_windows', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['dhuha', 'dzuhur', 'jumat', 'ashar'])->unique();
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();
        });

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->enum('type', ['libur', 'cuti_bersama', 'kokurikuler']);
            $table->string('description');
            $table->timestamps();
            $table->unique(['date', 'type']);
        });

        // Satu baris saja: area sekolah yang berlaku.
        Schema::create('attendance_areas', function (Blueprint $table) {
            $table->id();
            $table->json('base_geojson'); // polygon dasar dari Super Admin
            $table->unsignedTinyInteger('expansion_m')->default(0); // 0-50, per 5 m oleh Kepala Sekolah
            $table->unsignedSmallInteger('accuracy_limit_m')->default(50);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_areas');
        Schema::dropIfExists('calendar_events');
        Schema::dropIfExists('prayer_windows');
        Schema::dropIfExists('school_days');
    }
};
