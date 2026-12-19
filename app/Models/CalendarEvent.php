<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['date', 'type', 'description'])]
class CalendarEvent extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }
}
