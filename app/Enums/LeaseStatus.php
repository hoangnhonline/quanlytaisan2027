<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LeaseStatus: string implements HasColor, HasLabel
{
    case HieuLuc = 'hieu_luc';
    case KetThuc = 'ket_thuc';
    case Huy = 'huy';

    public function getLabel(): string
    {
        return match ($this) {
            self::HieuLuc => 'Đang hiệu lực',
            self::KetThuc => 'Đã kết thúc',
            self::Huy => 'Đã hủy',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::HieuLuc => 'success',
            self::KetThuc => 'gray',
            self::Huy => 'danger',
        };
    }
}
