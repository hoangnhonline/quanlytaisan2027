<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PropertyStatus: string implements HasColor, HasLabel
{
    case KhaoSat = 'khao_sat';
    case DangQuanLy = 'dang_quan_ly';
    case Ngung = 'ngung';

    public function getLabel(): string
    {
        return match ($this) {
            self::KhaoSat => 'Đang khảo sát',
            self::DangQuanLy => 'Đang quản lý',
            self::Ngung => 'Ngừng quản lý',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::KhaoSat => 'warning',
            self::DangQuanLy => 'success',
            self::Ngung => 'gray',
        };
    }
}
