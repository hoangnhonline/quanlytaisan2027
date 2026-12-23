<?php

namespace App\Models;

use App\Enums\MeterKind;
use Illuminate\Database\Eloquent\Model;

class MeterReading extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => MeterKind::class, 'old_value' => 'integer', 'new_value' => 'integer'];
    }
}
