<?php

namespace App\Filament\Resources\Statements\Pages;

use App\Enums\Permission;
use App\Enums\StatementStatus;
use App\Filament\Resources\MoneyOrders\MoneyOrderResource;
use App\Filament\Resources\Statements\StatementResource;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Models\OwnerStatement;
use App\Settlement\MoneyOrderService;
use App\Settlement\StatementService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewStatement extends ViewRecord
{
    protected static string $resource = StatementResource::class;

    public function getTitle(): string
    {
        return "Sao kê {$this->getRecord()->month()}, {$this->getRecord()->owner->name}";
    }

    protected function getHeaderActions(): array
    {
        $draft = fn (OwnerStatement $record): bool => $record->status === StatementStatus::Nhap;

        return [
            Action::make('submit')->label('Gửi duyệt và chuyển tiền')
                ->authorize(fn (): bool => Gate::allows(Permission::PreparePayouts))->visible($draft)
                ->modalDescription('Giám đốc duyệt xong thì kỳ này được chốt và chủ nhà xem được sao kê.')
                ->schema(fn (OwnerStatement $record): array => [
                    Money::input('amount')->label('Số tiền chuyển cho chủ nhà')->required()
                        ->default($max = app(MoneyOrderService::class)->payable($record))->maxValue($max)
                        ->helperText('Tối đa '.Money::format($max).'. Nhập 0 để chốt kỳ mà không chuyển.'),
                    Textarea::make('note')->label('Ghi chú')->maxLength(500),
                ])
                ->action(function (OwnerStatement $record, array $data, Action $action): void {
                    BusinessAction::run($action, fn () => app(MoneyOrderService::class)->requestPayout($record, (int) $data['amount'], $data['note'] ?? null), 'Đã gửi giám đốc duyệt');
                    $this->reload();
                }),
            Action::make('rebuild')->label('Tính lại')->color('gray')
                ->authorize(fn (): bool => Gate::allows(Permission::RecordMoney))->visible($draft)
                ->action(function (OwnerStatement $record, Action $action): void {
                    BusinessAction::run($action, fn () => app(StatementService::class)->build($record->owner, $record->period), 'Đã tính lại theo sổ cái');
                    $this->reload();
                }),
            Action::make('order')->label('Xem đề nghị chuyển tiền')->color('gray')
                ->visible(fn (OwnerStatement $record): bool => $record->payout !== null)
                ->url(fn (OwnerStatement $record): ?string => $record->payout ? MoneyOrderResource::getUrl('view', ['record' => $record->payout]) : null),
            Action::make('print')->label('In, lưu PDF')->color('gray')
                ->url(fn (OwnerStatement $record): string => route('statements.print', $record), shouldOpenInNewTab: true),
        ];
    }

    private function reload(): void
    {
        $this->redirect(StatementResource::getUrl('view', ['record' => $this->getRecord()]), navigate: false);
    }
}
