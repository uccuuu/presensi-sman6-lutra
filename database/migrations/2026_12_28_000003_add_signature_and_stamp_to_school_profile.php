<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Gambar tanda tangan dan stempel di kartu pelajar, disimpan di penyimpanan privat. */
    public function up(): void
    {
        Schema::table('school_profile', function (Blueprint $table) {
            $table->string('signature_path')->nullable()->after('card_date');
            $table->string('stamp_path')->nullable()->after('signature_path');
        });
    }

    public function down(): void
    {
        Schema::table('school_profile', function (Blueprint $table) {
            $table->dropColumn(['signature_path', 'stamp_path']);
        });
    }
};
