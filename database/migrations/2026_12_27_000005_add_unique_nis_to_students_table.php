<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Satu NIS untuk satu siswa; NIS kosong boleh banyak. */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->unique('nis');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['nis']);
        });
    }
};
