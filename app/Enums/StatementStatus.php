<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatementStatus: string implements HasColor, HasLabel
{
    case Nhap = 'nhap';
    case ChoDuyet = 'cho_duyet';
    case DaChot = 'da_chot';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nhap => 'Bản nháp',
            self::ChoDuyet => 'Chờ giám đốc duyệt',
            self::DaChot => 'Đã chốt',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Nhap => 'gray',
            self::ChoDuyet => 'warning',
            self::DaChot => 'success',
        };
    }
}
