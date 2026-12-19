<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Satu browser boleh dipakai beberapa akun; yang dibatasi adalah jumlah perangkat per akun.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropUnique(['token_hash']);
            $table->unique(['user_id', 'token_hash']);
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'token_hash']);
            $table->unique('token_hash');
        });
    }
};
