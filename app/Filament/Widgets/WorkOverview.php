<?php

namespace App\Filament\Widgets;

use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\Permission;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Leases\LeaseResource;
use App\Filament\Support\Money;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Gate;

class WorkOverview extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        return Gate::allows(Permission::ViewLeases);
    }

    protected function getStats(): array
    {
        $overdue = Invoice::overdue()->selectRaw('COUNT(*) AS n, COALESCE(SUM(total - paid), 0) AS money')->toBase()->first();
        $unpaid = Invoice::unpaid()->selectRaw('COALESCE(SUM(total - paid), 0) AS money')->toBase()->value('money');
        $waiting = Invoice::where('status', InvoiceStatus::ChoChiSo)->count();
        $expiring = Lease::where('status', LeaseStatus::HieuLuc)->whereRaw('COALESCE(ended_on, end_date) <= ?', [today()->addDays(90)->toDateString()])->count();

        return [
            Stat::make('Đã thu tháng này', Money::format((int) Payment::active()->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount')))->color('success'),
            Stat::make('Còn phải thu', Money::format((int) $unpaid))->url(InvoiceResource::getUrl()),
            Stat::make('Quá hạn', "{$overdue->n} hóa đơn")->description(Money::format((int) $overdue->money))->color($overdue->n ? 'danger' : 'gray')->url(InvoiceResource::getUrl()),
            Stat::make('Chờ nhập chỉ số', "{$waiting} hóa đơn")->color($waiting ? 'warning' : 'gray')->url(InvoiceResource::getUrl()),
            Stat::make('Hợp đồng hết hạn trong 90 ngày', (string) $expiring)->color($expiring ? 'warning' : 'gray')->url(LeaseResource::getUrl()),
        ];
    }
}
