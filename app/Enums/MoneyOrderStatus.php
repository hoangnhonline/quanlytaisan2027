<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MoneyOrderStatus: string implements HasColor, HasLabel
{
    case ChoDuyet = 'cho_duyet';
    case DaDuyet = 'da_duyet';
    case DaXong = 'da_xong';
    case TuChoi = 'tu_choi';
    case Huy = 'huy';
    case DaDao = 'da_dao';

    public function getLabel(): string
    {
        return match ($this) {
            self::ChoDuyet => 'Chờ duyệt',
            self::DaDuyet => 'Đã duyệt, chờ chuyển khoản',
            self::DaXong => 'Đã xong',
            self::TuChoi => 'Không duyệt',
            self::Huy => 'Đã hủy',
            self::DaDao => 'Đã đảo',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::ChoDuyet => 'warning',
            self::DaDuyet => 'info',
            self::DaXong => 'success',
            self::TuChoi => 'danger',
            self::Huy => 'gray',
            self::DaDao => 'gray',
        };
    }

    /** Đề nghị còn đang giữ chỗ số tiền. */
    public static function open(): array
    {
        return [self::ChoDuyet, self::DaDuyet];
    }
}
