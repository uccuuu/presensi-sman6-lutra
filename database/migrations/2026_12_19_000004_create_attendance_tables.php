<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->enum('type', ['masuk', 'pulang']);
            $table->timestamp('recorded_at'); // waktu server, bukan waktu perangkat
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->decimal('accuracy_m', 7, 1);
            $table->decimal('distance_to_edge_m', 8, 1); // negatif = di dalam area
            $table->string('photo_path')->nullable(); // null setelah swafoto dihapus akhir semester
            $table->timestamps();
            $table->unique(['user_id', 'date', 'type']);
        });

        Schema::create('daily_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->enum('status', ['hadir', 'terlambat', 'cepat_pulang', 'izin', 'sakit', 'dinas_luar', 'alpa']);
            $table->unsignedSmallInteger('late_minutes')->nullable();
            $table->boolean('missing_check_in')->default(false);
            $table->boolean('missing_check_out')->default(false);
            $table->enum('source', ['otomatis', 'koreksi'])->default('otomatis');
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('correction_reason')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'date']);
            $table->index(['date', 'status']);
        });

        Schema::create('prayer_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->enum('type', ['dhuha', 'dzuhur', 'jumat', 'ashar']);
            $table->enum('status', ['hadir', 'berhalangan', 'tidak_sholat']);
            $table->timestamp('recorded_at')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->decimal('accuracy_m', 7, 1)->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'date', 'type']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['izin', 'sakit', 'dinas_luar', 'cepat_pulang']);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->enum('status', ['menunggu', 'disetujui', 'ditolak'])->default('menunggu');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'starts_on']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('prayer_attendances');
        Schema::dropIfExists('daily_statuses');
        Schema::dropIfExists('attendances');
    }
};
