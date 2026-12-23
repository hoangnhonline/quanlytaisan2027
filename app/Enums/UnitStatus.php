<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum UnitStatus: string implements HasColor, HasLabel
{
    case Trong = 'trong';
    case DangThue = 'dang_thue';
    case Ngung = 'ngung';

    public function getLabel(): string
    {
        return match ($this) {
            self::Trong => 'Đang trống',
            self::DangThue => 'Đang thuê',
            self::Ngung => 'Ngừng sử dụng',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Trong => 'warning',
            self::DangThue => 'success',
            self::Ngung => 'gray',
        };
    }
}
