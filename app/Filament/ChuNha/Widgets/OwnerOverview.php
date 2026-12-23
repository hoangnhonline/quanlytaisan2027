<?php

namespace App\Filament\ChuNha\Widgets;

use App\Enums\LedgerAccount;
use App\Enums\LedgerKind;
use App\Enums\RepairStatus;
use App\Enums\UnitStatus;
use App\Filament\ChuNha\Resources\Entries\EntryResource;
use App\Filament\ChuNha\Resources\Leases\LeaseResource;
use App\Filament\ChuNha\Resources\Properties\PropertyResource;
use App\Filament\ChuNha\Resources\Repairs\RepairResource;
use App\Filament\Support\Money;
use App\Ledger\Ledger;
use App\Models\Invoice;
use App\Models\LedgerTransaction;
use App\Models\Payment;
use App\Models\Unit;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class OwnerOverview extends StatsOverviewWidget
{
    protected int|array|null $columns = ['default' => 1, 'sm' => 2, 'lg' => 3];

    protected function getStats(): array
    {
        $owner = auth()->user()->owner;

        if (! $owner) {
            return [];
        }

        $ledger = app(Ledger::class);
        $mine = fn (Builder $query) => $query->where('owner_id', $owner->id);
        $units = Unit::whereHas('property', $mine)->where('status', '!=', UnitStatus::Ngung);
        $rented = (clone $units)->where('status', UnitStatus::DangThue)->count();
        $rent = Payment::active()->whereHas('invoice.lease.unit.property', $mine)->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->toBase()->selectRaw('COALESCE(SUM(rent_amount), 0) AS rent, COALESCE(SUM(fee_amount), 0) AS fee')->first();
        $paid = LedgerTransaction::where('owner_id', $owner->id)->where('kind', LedgerKind::OwnerPayout)->whereDoesntHave('reversal')->where('occurred_at', '>=', now()->startOfYear())->sum('amount');
        $overdue = Invoice::overdue()->whereHas('lease.unit.property', $mine)->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(total - paid), 0) AS money')->first();
        $todo = RepairResource::getEloquentQuery()->whereIn('status', [RepairStatus::ChoDuyet, RepairStatus::ChoUng, RepairStatus::ChoDuyetThem])->count();
        $reserve = $ledger->balance(LedgerAccount::OwnerReserve, $owner);

        return [
            Stat::make('Tiền thuê công ty đang giữ cho anh/chị', Money::format($ledger->balance(LedgerAccount::OwnerRent, $owner)))
                ->description('Sau khi trừ hoa hồng, chờ chuyển')->color('success')->url(EntryResource::getUrl()),
            Stat::make('Tiền thuê đã thu tháng '.now()->format('m/Y'), Money::format((int) $rent->rent))
                ->description('Hoa hồng công ty '.Money::format((int) $rent->fee))->url(EntryResource::getUrl()),
            Stat::make('Đã chuyển cho anh/chị năm '.now()->year, Money::format((int) $paid))->url(EntryResource::getUrl()),
            Stat::make('Đang cho thuê', $rented.'/'.(clone $units)->count())->description('căn, phòng')->url(PropertyResource::getUrl()),
            Stat::make('Khách trả chậm', $overdue->n ? Money::format((int) $overdue->money) : 'Không có')
                ->description($overdue->n ? "{$overdue->n} kỳ quá hạn, gồm điện nước" : null)->color($overdue->n ? 'danger' : 'gray')->url(LeaseResource::getUrl()),
            Stat::make('Sửa chữa chờ anh/chị', $todo ? "{$todo} việc" : 'Không có')
                ->description('Quỹ dự phòng '.Money::format($reserve))->color($todo ? 'warning' : 'gray')->url(RepairResource::getUrl()),
        ];
    }
}
