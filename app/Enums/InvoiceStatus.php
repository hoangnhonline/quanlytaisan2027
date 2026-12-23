<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InvoiceStatus: string implements HasColor, HasLabel
{
    case ChoChiSo = 'cho_chi_so';
    case ChoThu = 'cho_thu';
    case ThuMotPhan = 'thu_mot_phan';
    case DaThu = 'da_thu';
    case Huy = 'huy';

    public function getLabel(): string
    {
        return match ($this) {
            self::ChoChiSo => 'Chờ nhập chỉ số',
            self::ChoThu => 'Chờ thu',
            self::ThuMotPhan => 'Thu một phần',
            self::DaThu => 'Đã thu đủ',
            self::Huy => 'Đã hủy',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::ChoChiSo => 'warning',
            self::ChoThu => 'info',
            self::ThuMotPhan => 'warning',
            self::DaThu => 'success',
            self::Huy => 'gray',
        };
    }
}
