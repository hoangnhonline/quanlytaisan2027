<?php

namespace App\Filament\Resources\MoneyOrders\Pages;

use App\Enums\Permission;
use App\Filament\Resources\MoneyOrders\MoneyOrderResource;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Filament\Widgets\CashOverview;
use App\Settlement\MoneyOrderService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListMoneyOrders extends ListRecords
{
    protected static string $resource = MoneyOrderResource::class;

    protected static ?string $title = 'Duyệt chi';

    protected function getHeaderWidgets(): array
    {
        return [CashOverview::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('withdraw')->label('Rút doanh thu công ty')
                ->authorize(fn (): bool => Gate::allows(Permission::PreparePayouts))
                ->modalDescription('Chuyển hoa hồng và phí đã ghi nhận ra khỏi tài khoản đang giữ tiền hộ. Giám đốc duyệt rồi mới chuyển khoản.')
                ->schema(fn (): array => [
                    Money::input('amount')->label('Số tiền')->required()->minValue(1)
                        ->default($max = app(MoneyOrderService::class)->withdrawable())->maxValue($max)->helperText('Tối đa '.Money::format($max)),
                    Textarea::make('reason')->label('Ghi chú')->required()->maxLength(500)->default('Rút hoa hồng tháng '.now()->format('m/Y')),
                ])
                ->action(fn (array $data, Action $action) => BusinessAction::run($action, fn () => app(MoneyOrderService::class)
                    ->requestWithdrawal((int) $data['amount'], $data['reason']), 'Đã gửi giám đốc duyệt')),
        ];
    }
}
