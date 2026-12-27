<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Alamat bertingkat: address = jalan/dusun/desa; kartu pelajar hanya menampilkan sampai kecamatan. */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('district')->nullable()->after('address');
            $table->string('regency')->nullable()->after('district');
            $table->string('province')->nullable()->after('regency');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['district', 'regency', 'province']);
        });
    }
};
