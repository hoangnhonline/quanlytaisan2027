<?php

namespace App\Models;

use App\Enums\InvoiceLineKind;
use Illuminate\Database\Eloquent\Model;

class InvoiceLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => InvoiceLineKind::class, 'quantity' => 'integer', 'unit_price' => 'integer', 'amount' => 'integer'];
    }
}
