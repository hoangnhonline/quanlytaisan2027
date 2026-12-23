<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MoneyOrderKind: string implements HasColor, HasLabel
{
    case ChuyenChuNha = 'chuyen_chu_nha';
    case RutDoanhThu = 'rut_doanh_thu';
    case TruCocNo = 'tru_coc_no';
    case TruCocHong = 'tru_coc_hong';

    public function getLabel(): string
    {
        return match ($this) {
            self::ChuyenChuNha => 'Chuyển tiền cho chủ nhà',
            self::RutDoanhThu => 'Rút doanh thu công ty',
            self::TruCocNo => 'Trừ cọc trả hóa đơn còn nợ',
            self::TruCocHong => 'Trừ cọc vì hư hỏng',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::ChuyenChuNha => 'info',
            self::RutDoanhThu => 'success',
            self::TruCocNo => 'warning',
            self::TruCocHong => 'danger',
        };
    }

    /** Trừ cọc chỉ chuyển giữa các tài khoản sổ, không có giao dịch ngân hàng. */
    public function needsBankTransfer(): bool
    {
        return in_array($this, [self::ChuyenChuNha, self::RutDoanhThu], true);
    }
}
