<?php

namespace App\Filament\Widgets;

use App\Enums\LedgerAccount;
use App\Enums\Permission;
use App\Filament\Support\Money;
use App\Ledger\Ledger;
use App\Settlement\MoneyOrderService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Gate;

/** Để đối chiếu với số dư thật trên ngân hàng. */
class CashOverview extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    public static function canView(): bool
    {
        return Gate::allows(Permission::RecordMoney);
    }

    protected function getStats(): array
    {
        $ledger = app(Ledger::class);
        $bank = $ledger->balance(LedgerAccount::Bank);

        return [
            Stat::make('Số dư ngân hàng theo sổ', Money::format($bank))->description('Phải khớp với sao kê ngân hàng'),
            Stat::make('Đang giữ hộ', Money::format($bank - $ledger->balance(LedgerAccount::FeeIncome)))->description('Tiền của chủ nhà, tiền cọc, điện nước'),
            Stat::make('Doanh thu công ty còn rút được', Money::format(app(MoneyOrderService::class)->withdrawable()))->color('success'),
        ];
    }
}
