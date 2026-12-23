<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LedgerAccount: string implements HasLabel
{
    case Bank = 'bank';
    case OwnerRent = 'owner_rent';
    case OwnerAdvance = 'owner_advance';
    case OwnerReserve = 'owner_reserve';
    case Deposit = 'deposit';
    case Utility = 'utility';
    case FeeIncome = 'fee_income';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bank => 'Ngân hàng',
            self::OwnerRent => 'Tiền thuê của chủ nhà',
            self::OwnerAdvance => 'Tiền ứng sửa chữa',
            self::OwnerReserve => 'Quỹ dự phòng của chủ nhà',
            self::Deposit => 'Tiền cọc đang giữ',
            self::Utility => 'Điện nước thu hộ',
            self::FeeIncome => 'Doanh thu công ty',
        };
    }

    /** Ngân hàng tăng bên nợ; các tài khoản còn lại tăng bên có. */
    public function increasesOnDebit(): bool
    {
        return $this === self::Bank;
    }

    /** Tiền công ty giữ hộ: không bao giờ được chi quá số đang giữ. */
    public function isHeldForOthers(): bool
    {
        return ! in_array($this, [self::Bank, self::FeeIncome], true);
    }
}
