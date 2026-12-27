<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jabatan guru (mis. Wakasek kurikulum); kosong ditampilkan "-". */
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('position')->nullable()->after('gender');
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
