<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MeterKind: string implements HasColor, HasLabel
{
    case Dien = 'dien';
    case Nuoc = 'nuoc';

    public function getLabel(): string
    {
        return match ($this) {
            self::Dien => 'Điện',
            self::Nuoc => 'Nước',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Dien => 'warning',
            self::Nuoc => 'info',
        };
    }
}
