<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('type', ['ekstrakurikuler', 'kokurikuler']);
            $table->foreignId('coach_id')->nullable()->constrained('users')->nullOnDelete(); // pembina
            $table->timestamps();
        });

        Schema::create('activity_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['activity_id', 'student_id']);
        });

        Schema::create('activity_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->time('starts_at'); // jam mulai presensi
            $table->time('ends_at'); // jam selesai presensi
            $table->timestamps();
        });

        Schema::create('activity_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['hadir', 'izin', 'sakit', 'alpa'])->default('hadir');
            $table->timestamp('recorded_at')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->decimal('accuracy_m', 7, 1)->nullable();
            $table->string('photo_path')->nullable();
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('correction_reason')->nullable();
            $table->timestamps();
            $table->unique(['activity_session_id', 'student_id']);
        });

        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->unsignedTinyInteger('period'); // jam ke-
            $table->text('material');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['date', 'teacher_id']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->enum('target_type', ['semua', 'jenjang', 'kelas', 'kegiatan']);
            $table->unsignedBigInteger('target_id')->nullable(); // grade, school_class_id, atau activity_id
            $table->string('title');
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('journals');
        Schema::dropIfExists('activity_attendances');
        Schema::dropIfExists('activity_sessions');
        Schema::dropIfExists('activity_members');
        Schema::dropIfExists('activities');
    }
};
