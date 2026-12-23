<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum Role: string implements HasColor, HasLabel
{
    case GiamDoc = 'giam_doc';
    case VanHanh = 'van_hanh';
    case KeToan = 'ke_toan';
    case ChuNha = 'chu_nha';

    public function getLabel(): string
    {
        return match ($this) {
            self::GiamDoc => 'Giám đốc',
            self::VanHanh => 'Vận hành',
            self::KeToan => 'Kế toán',
            self::ChuNha => 'Chủ nhà',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::GiamDoc => 'danger',
            self::VanHanh => 'info',
            self::KeToan => 'warning',
            self::ChuNha => 'gray',
        };
    }

    public function isStaff(): bool
    {
        return $this !== self::ChuNha;
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::GiamDoc => [
                Permission::ManageUsers,
                Permission::ViewAuditLogs,
                Permission::ViewProperties,
                Permission::ManageProperties,
                Permission::ViewBankAccounts,
                Permission::ManageBankAccounts,
                Permission::DeleteDocuments,
                Permission::ViewLeases,
                Permission::ManageLeases,
                Permission::ViewTenantDocuments,
                Permission::ManageRates,
                Permission::ViewRates,
                Permission::ProposeRepairs,
                Permission::ViewRepairs,
                Permission::RecordMoney,
                Permission::ApprovePayouts,
            ],
            self::VanHanh => [
                Permission::ViewLeases,
                Permission::ManageLeases,
                Permission::ViewProperties,
                Permission::ManageProperties,
                Permission::ViewRates,
                Permission::ProposeRepairs,
                Permission::ViewRepairs,
            ],
            self::KeToan => [
                Permission::ViewLeases,
                Permission::ViewTenantDocuments,
                Permission::ViewProperties,
                Permission::ViewBankAccounts,
                Permission::ViewRates,
                Permission::ViewRepairs,
                Permission::RecordMoney,
                Permission::PreparePayouts,
            ],
            // Chủ nhà xem dữ liệu của mình qua cổng riêng, lọc theo owner_id.
            self::ChuNha => [
                Permission::ApproveRepairs,
            ],
        };
    }

    public function can(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }
}
