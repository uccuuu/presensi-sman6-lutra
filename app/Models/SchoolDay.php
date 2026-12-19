<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['day', 'is_active', 'check_in_at', 'check_out_at'])]
class SchoolDay extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
