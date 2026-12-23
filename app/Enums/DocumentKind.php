<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DocumentKind: string implements HasColor, HasLabel
{
    case UyQuyen = 'uy_quyen';
    case PhapLy = 'phap_ly';
    case HopDong = 'hop_dong';
    case TuyThan = 'tuy_than';
    case Anh = 'anh';
    case ChungTu = 'chung_tu';

    public function getLabel(): string
    {
        return match ($this) {
            self::UyQuyen => 'Giấy ủy quyền',
            self::PhapLy => 'Giấy tờ pháp lý',
            self::HopDong => 'Hợp đồng',
            self::TuyThan => 'Giấy tờ tùy thân',
            self::Anh => 'Ảnh hiện trạng',
            self::ChungTu => 'Chứng từ',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::UyQuyen => 'danger',
            self::PhapLy => 'warning',
            self::HopDong => 'info',
            self::TuyThan => 'danger',
            self::Anh => 'success',
            self::ChungTu => 'gray',
        };
    }
}
