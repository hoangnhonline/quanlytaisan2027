<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CommissionKind: string implements HasColor, HasLabel
{
    case ChoThue = 'cho_thue';
    case SuaChua = 'sua_chua';
    case Ban = 'ban';

    public function getLabel(): string
    {
        return match ($this) {
            self::ChoThue => 'Cho thuê',
            self::SuaChua => 'Quản lý sửa chữa',
            self::Ban => 'Bán',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::ChoThue => 'success',
            self::SuaChua => 'warning',
            self::Ban => 'info',
        };
    }
}
