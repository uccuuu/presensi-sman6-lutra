<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Guru pengganti selama guru izin: satu baris per tanggal dan kelas. */
    public function up(): void
    {
        Schema::create('substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete(); // guru penggantinya
            $table->timestamps();
            $table->unique(['leave_request_id', 'date', 'school_class_id']);
            $table->index(['teacher_id', 'date']);
        });
        // Terisi bila jurnal ditulis guru pengganti: guru yang digantikannya.
        Schema::table('journals', fn (Blueprint $table) => $table->foreignId('replaces_teacher_id')->nullable()->constrained('teachers')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('journals', fn (Blueprint $table) => $table->dropConstrainedForeignId('replaces_teacher_id'));
        Schema::dropIfExists('substitutions');
    }
};
