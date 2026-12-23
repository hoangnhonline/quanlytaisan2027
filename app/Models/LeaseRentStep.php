<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaseRentStep extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['from_date' => 'immutable_date:Y-m-d', 'rent' => 'integer'];
    }
}
