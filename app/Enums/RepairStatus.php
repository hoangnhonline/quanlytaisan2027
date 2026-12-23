<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RepairStatus: string implements HasColor, HasLabel
{
    case Nhap = 'nhap';
    case ChoDuyet = 'cho_duyet';
    case YeuCauChinh = 'yeu_cau_chinh';
    case ChoUng = 'cho_ung';
    case SanSang = 'san_sang';
    case ThiCong = 'thi_cong';
    case ChoDuyetThem = 'cho_duyet_them';
    case HoanThanh = 'hoan_thanh';
    case Huy = 'huy';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nhap => 'Đang soạn',
            self::ChoDuyet => 'Chờ chủ nhà duyệt',
            self::YeuCauChinh => 'Chủ nhà yêu cầu chỉnh',
            self::ChoUng => 'Chờ chủ nhà ứng tiền',
            self::SanSang => 'Đã ứng đủ, chờ thi công',
            self::ThiCong => 'Đang thi công',
            self::ChoDuyetThem => 'Chờ duyệt chi thêm',
            self::HoanThanh => 'Đã nghiệm thu',
            self::Huy => 'Đã hủy',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Nhap => 'gray',
            self::ChoDuyet => 'warning',
            self::YeuCauChinh => 'danger',
            self::ChoUng => 'warning',
            self::SanSang => 'info',
            self::ThiCong => 'info',
            self::ChoDuyetThem => 'warning',
            self::HoanThanh => 'success',
            self::Huy => 'gray',
        };
    }
}
