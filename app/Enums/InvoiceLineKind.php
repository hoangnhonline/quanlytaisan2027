<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InvoiceLineKind: string implements HasColor, HasLabel
{
    case Thue = 'thue';
    case Dien = 'dien';
    case Nuoc = 'nuoc';

    public function getLabel(): string
    {
        return match ($this) {
            self::Thue => 'Tiền thuê',
            self::Dien => 'Tiền điện',
            self::Nuoc => 'Tiền nước',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Thue => 'success',
            self::Dien => 'warning',
            self::Nuoc => 'info',
        };
    }
}
