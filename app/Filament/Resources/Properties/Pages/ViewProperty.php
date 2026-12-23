<?php

namespace App\Filament\Resources\Properties\Pages;

use App\Enums\LedgerAccount;
use App\Enums\Permission;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Filament\Support\MoneyForm;
use App\Ledger\Ledger;
use App\Ledger\MoneyFlows;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewProperty extends ViewRecord
{
    protected static string $resource = PropertyResource::class;

    protected function getHeaderActions(): array
    {
        $held = fn (Property $record): int => app(Ledger::class)->balance(LedgerAccount::Utility, $record->owner, $record);

        return [
            Action::make('payUtilities')->label('Trả điện nước')->color('gray')
                ->authorize(fn (): bool => Gate::allows(Permission::RecordMoney))
                ->visible(fn (Property $record): bool => $held($record) > 0)
                ->modalHeading('Trả tiền điện nước cho nhà cung cấp')
                ->modalDescription(fn (Property $record): string => 'Đang giữ '.Money::format($held($record)).' tiền điện nước khách của tài sản này đã trả.')
                ->schema(fn (Property $record): array => MoneyForm::schema($held($record)))
                ->action(fn (Property $record, array $data, Action $action) => BusinessAction::run($action, fn () => app(MoneyFlows::class)
                    ->payUtilities($record, (int) $data['amount'], "utility:{$data['key']}", at: CarbonImmutable::parse($data['paid_at']), bankRef: $data['bank_ref']), 'Đã ghi nhận trả điện nước')),
            EditAction::make(),
        ];
    }
}
