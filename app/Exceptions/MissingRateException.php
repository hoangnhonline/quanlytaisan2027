<?php

namespace App\Exceptions;

use App\Enums\CommissionKind;
use App\Models\Property;

class MissingRateException extends BusinessException
{
    public static function for(Property $property, CommissionKind $kind): self
    {
        return new self("Chưa cài tỷ lệ \"{$kind->getLabel()}\" cho {$property->name} hoặc chủ nhà.");
    }
}
