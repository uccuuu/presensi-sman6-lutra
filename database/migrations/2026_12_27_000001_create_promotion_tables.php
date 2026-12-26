<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kenaikan kelas (FR-DATA-03): admin membuka periode, wali kelas mengonfirmasi tiap siswa, admin memproses. */
return new class extends Migration
{
    public function up(): void
    {
        // Siswa yang putus sekolah atau mengundurkan diri.
        Schema::table('students', function (Blueprint $table) {
            $table->enum('status', ['aktif', 'lulus', 'pindah', 'keluar'])->default('aktif')->change();
        });

        Schema::create('promotion_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('to_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('promotion_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            // null untuk kelas XII: siswa yang naik dinyatakan lulus.
            $table->foreignId('next_class_id')->nullable()->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('repeat_class_id')->nullable()->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['promotion_period_id', 'school_class_id']);
        });

        Schema::create('promotion_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->enum('decision', ['naik', 'tidak_naik', 'lulus', 'pindah', 'keluar']);
            $table->string('note', 300)->nullable();
            $table->timestamps();
            $table->unique(['promotion_class_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_decisions');
        Schema::dropIfExists('promotion_classes');
        Schema::dropIfExists('promotion_periods');
        Schema::table('students', function (Blueprint $table) {
            $table->enum('status', ['aktif', 'lulus', 'pindah'])->default('aktif')->change();
        });
    }
};
