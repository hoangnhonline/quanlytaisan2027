<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RepairDecision: string implements HasColor, HasLabel
{
    case Duyet = 'duyet';
    case YeuCauChinh = 'yeu_cau_chinh';
    case DuyetThem = 'duyet_them';
    case KhongDuyetThem = 'khong_duyet_them';
    case DungTienThue = 'dung_tien_thue';
    case DungQuy = 'dung_quy';
    case GiuTienDu = 'giu_tien_du';

    public function getLabel(): string
    {
        return match ($this) {
            self::Duyet => 'Duyệt phương án',
            self::YeuCauChinh => 'Yêu cầu chỉnh',
            self::DuyetThem => 'Duyệt chi thêm',
            self::KhongDuyetThem => 'Không duyệt chi thêm',
            self::DungTienThue => 'Đồng ý dùng tiền thuê để ứng',
            self::DungQuy => 'Đồng ý dùng quỹ dự phòng để ứng',
            self::GiuTienDu => 'Giữ tiền dư trong quỹ dự phòng',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Duyet => 'success',
            self::YeuCauChinh => 'danger',
            self::DuyetThem => 'success',
            self::KhongDuyetThem => 'danger',
            self::DungTienThue => 'info',
            self::DungQuy => 'info',
            self::GiuTienDu => 'info',
        };
    }
}
