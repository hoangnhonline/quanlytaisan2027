<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LedgerKind: string implements HasLabel
{
    case RentReceived = 'rent_received';
    case UtilityPaid = 'utility_paid';
    case DepositReceived = 'deposit_received';
    case DepositRefunded = 'deposit_refunded';
    case AdvanceReceived = 'advance_received';
    case AdvanceFromRent = 'advance_from_rent';
    case AdvanceFromReserve = 'advance_from_reserve';
    case AdvanceKept = 'advance_kept';
    case ContractorPaid = 'contractor_paid';
    case RepairFee = 'repair_fee';
    case AdvanceRefunded = 'advance_refunded';
    case ReserveReceived = 'reserve_received';
    case ReserveSpent = 'reserve_spent';
    case ReserveRefunded = 'reserve_refunded';
    case OwnerPayout = 'owner_payout';
    case DepositToDebt = 'deposit_to_debt';
    case DepositToOwner = 'deposit_to_owner';
    case RevenueWithdrawn = 'revenue_withdrawn';
    case Reversal = 'reversal';

    public function getLabel(): string
    {
        return match ($this) {
            self::RentReceived => 'Khách trả tiền thuê, điện nước',
            self::UtilityPaid => 'Trả tiền điện nước cho nhà cung cấp',
            self::DepositReceived => 'Nhận tiền cọc',
            self::DepositRefunded => 'Hoàn tiền cọc',
            self::AdvanceReceived => 'Chủ nhà ứng tiền sửa chữa',
            self::AdvanceFromRent => 'Dùng tiền thuê để ứng sửa chữa',
            self::AdvanceFromReserve => 'Dùng quỹ dự phòng để ứng sửa chữa',
            self::AdvanceKept => 'Giữ tiền ứng còn dư vào quỹ dự phòng',
            self::ContractorPaid => 'Trả nhà thầu',
            self::RepairFee => 'Phí quản lý sửa chữa',
            self::AdvanceRefunded => 'Hoàn tiền ứng còn dư',
            self::ReserveReceived => 'Chủ nhà nộp quỹ dự phòng',
            self::ReserveSpent => 'Chi khẩn cấp từ quỹ dự phòng',
            self::ReserveRefunded => 'Hoàn quỹ dự phòng',
            self::OwnerPayout => 'Chuyển tiền thuê cho chủ nhà',
            self::DepositToDebt => 'Trừ cọc trả hóa đơn còn nợ',
            self::DepositToOwner => 'Trừ cọc bồi thường chủ nhà',
            self::RevenueWithdrawn => 'Rút doanh thu công ty',
            self::Reversal => 'Bút toán đảo',
        };
    }
}
