<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PropertyType: string implements HasColor, HasLabel
{
    case Nha = 'nha';
    case CanHo = 'can_ho';
    case NhaTro = 'nha_tro';
    case MatBang = 'mat_bang';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nha => 'Nhà ở',
            self::CanHo => 'Căn hộ',
            self::NhaTro => 'Nhà trọ',
            self::MatBang => 'Mặt bằng',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Nha => 'info',
            self::CanHo => 'success',
            self::NhaTro => 'warning',
            self::MatBang => 'gray',
        };
    }
}
