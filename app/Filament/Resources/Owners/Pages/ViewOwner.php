<?php

namespace App\Filament\Resources\Owners\Pages;

use App\Enums\LedgerAccount;
use App\Enums\Permission;
use App\Filament\Resources\Owners\OwnerResource;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\MoneyForm;
use App\Ledger\Ledger;
use App\Ledger\MoneyFlows;
use App\Models\Owner;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewOwner extends ViewRecord
{
    use FillsBankAccount;

    protected static string $resource = OwnerResource::class;

    protected function getHeaderActions(): array
    {
        $canRecordMoney = fn (): bool => Gate::allows(Permission::RecordMoney);
        $balance = fn (Owner $record): int => app(Ledger::class)->balance(LedgerAccount::OwnerReserve, $record);

        return [
            Action::make('receiveReserve')->label('Nhận quỹ dự phòng')
                ->authorize($canRecordMoney)
                ->schema(fn (): array => MoneyForm::schema())
                ->action(fn (Owner $record, array $data, Action $action) => BusinessAction::run($action, fn () => app(MoneyFlows::class)
                    ->receiveReserve($record, (int) $data['amount'], "reserve:{$data['key']}", CarbonImmutable::parse($data['paid_at']), $data['bank_ref']), 'Đã ghi nhận quỹ dự phòng')),
            Action::make('refundReserve')->label('Hoàn quỹ dự phòng')->color('gray')
                ->authorize($canRecordMoney)
                ->visible(fn (Owner $record): bool => $balance($record) > 0)
                ->schema(fn (Owner $record): array => MoneyForm::schema($balance($record)))
                ->action(fn (Owner $record, array $data, Action $action) => BusinessAction::run($action, fn () => app(MoneyFlows::class)
                    ->refundReserve($record, (int) $data['amount'], "reserve-refund:{$data['key']}", CarbonImmutable::parse($data['paid_at']), $data['bank_ref']), 'Đã ghi nhận hoàn quỹ')),
            EditAction::make(),
        ];
    }
}
