<?php

use App\Enums\Role as RoleName;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /** Database yang sudah berjalan tidak di-seed ulang, jadi peran barunya ditambah di sini. */
    public function up(): void
    {
        Role::findOrCreate(RoleName::Osis->value, 'web');
    }
};
