<?php

namespace App\Filament\Resources\Repairs\RelationManagers;

use App\Enums\Permission;
use App\Enums\RepairStatus;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Models\RepairExpense;
use App\Repairs\RepairService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class ExpensesRelationManager extends RelationManager
{
    protected static string $relationship = 'expenses';

    protected static ?string $title = 'Khoản chi';

    protected static ?string $modelLabel = 'khoản chi';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('spent_at')->label('Ngày')->date('d/m/Y'),
                TextColumn::make('vendor')->label('Nhà thầu')->description(fn (RepairExpense $record): ?string => $record->note),
                TextColumn::make('amount')->label('Số tiền')->alignEnd()->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('bank_ref')->label('Mã ngân hàng')
                    ->description(fn (RepairExpense $record): ?string => $record->reversed_at ? 'Đã đảo: '.$record->reverse_reason : null),
            ])
            ->emptyStateHeading('Chưa chi khoản nào')
            ->recordActions([
                Action::make('reverse')->label('Đảo')->color('danger')
                    ->authorize(fn (): bool => Gate::allows(Permission::RecordMoney))
                    ->visible(fn (RepairExpense $record): bool => $record->reversed_at === null && in_array($this->getOwnerRecord()->status, [RepairStatus::ThiCong, RepairStatus::ChoDuyetThem, RepairStatus::ChoUng], true))
                    ->modalHeading('Đảo khoản chi ghi nhầm')
                    ->schema([Textarea::make('reason')->label('Lý do')->required()->maxLength(500)])
                    ->action(function (RepairExpense $record, array $data, Action $action): void {
                        BusinessAction::run($action, fn () => app(RepairService::class)->reverseExpense($record, $data['reason']), 'Đã đảo khoản chi');
                        $this->dispatch('repair-changed');
                    }),
            ]);
    }
}
