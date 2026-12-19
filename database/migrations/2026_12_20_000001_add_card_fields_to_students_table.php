<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Isian kartu pelajar fisik; boleh kosong sampai data dari sekolah diimpor.
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('nis')->nullable()->after('nisn');
            $table->string('birth_place')->nullable()->after('gender');
            $table->date('birth_date')->nullable()->after('birth_place');
            $table->string('religion')->nullable()->after('birth_date');
            $table->string('address')->nullable()->after('religion');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['nis', 'birth_place', 'birth_date', 'religion', 'address']);
        });
    }
};
