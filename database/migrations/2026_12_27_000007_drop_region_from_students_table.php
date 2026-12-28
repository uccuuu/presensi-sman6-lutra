<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Alamat kembali satu kolom; kolom kecamatan/kabupaten/provinsi sementara dihapus bila sudah sempat dibuat. */
    public function up(): void
    {
        $columns = array_values(array_filter(['district', 'regency', 'province'], fn (string $column) => Schema::hasColumn('students', $column)));

        if ($columns !== []) {
            Schema::table('students', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }

    public function down(): void
    {
        //
    }
};
