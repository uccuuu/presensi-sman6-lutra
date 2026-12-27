<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Sandi awal terenkripsi agar admin bisa melihatnya lagi; dihapus saat pengguna mengganti sandi. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('initial_password')->nullable()->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('initial_password');
        });
    }
};
