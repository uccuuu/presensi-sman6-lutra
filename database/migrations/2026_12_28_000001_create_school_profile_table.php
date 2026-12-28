<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Satu baris pengaturan sekolah yang diisi admin: isi kartu pelajar dan batas absen masuk. */
    public function up(): void
    {
        Schema::create('school_profile', function (Blueprint $table) {
            $table->id();
            $table->text('vision')->nullable();
            $table->json('missions')->nullable();
            $table->string('principal', 150)->nullable();
            $table->string('principal_nip', 30)->nullable();
            $table->date('card_date')->nullable();
            // Menit setelah jam masuk; lewat dari itu absen masuk ditutup. Kosong: dibuka sampai jam pulang.
            $table->unsignedSmallInteger('late_tolerance_minutes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_profile');
    }
};
