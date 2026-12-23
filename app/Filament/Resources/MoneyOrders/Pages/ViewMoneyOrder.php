<?php

namespace App\Filament\Resources\MoneyOrders\Pages;

use App\Enums\MoneyOrderStatus as Status;
use App\Enums\Permission;
use App\Filament\Resources\MoneyOrders\MoneyOrderResource;
use App\Filament\Resources\Statements\StatementResource;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Filament\Support\MoneyForm;
use App\Models\MoneyOrder;
use App\Settlement\MoneyOrderService;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewMoneyOrder extends ViewRecord
{
    protected static string $resource = MoneyOrderResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->kind->getLabel();
    }

    protected function getHeaderActions(): array
    {
        $service = fn (): MoneyOrderService => app(MoneyOrderService::class);

        return [
            $this->step('approve', 'Duyệt', fn (): bool => Gate::allows(Permission::ApprovePayouts), [Status::ChoDuyet], fn (MoneyOrder $order) => $service()->approve($order), 'Đã duyệt')
                ->color('success')->requiresConfirmation()
                ->modalDescription(fn (MoneyOrder $record): string => match (true) {
                    ! $record->kind->needsBankTransfer() => 'Trừ '.Money::format($record->amount).' tiền cọc ngay khi duyệt.',
                    $record->amount === 0 => 'Chốt kỳ, không chuyển tiền. Chủ nhà sẽ xem được sao kê.',
                    default => 'Duyệt '.Money::format($record->amount).'. Kế toán chuyển khoản sau khi duyệt.',
                }),
            $this->step('reject', 'Không duyệt', fn (): bool => Gate::allows(Permission::ApprovePayouts), [Status::ChoDuyet], fn (MoneyOrder $order, array $data) => $service()->reject($order, $data['note']), 'Đã trả lại kế toán')
                ->color('danger')->schema([Textarea::make('note')->label('Lý do')->required()->maxLength(500)]),
            $this->step('pay', 'Đã chuyển khoản', fn (): bool => Gate::allows(Permission::RecordMoney), [Status::DaDuyet], fn (MoneyOrder $order, array $data) => $service()
                ->pay($order, CarbonImmutable::parse($data['paid_at']), $data['bank_ref']), 'Đã ghi sổ')
                ->modalDescription(fn (MoneyOrder $record): string => 'Ghi nhận sau khi đã chuyển '.Money::format($record->amount).' trên ngân hàng.')
                ->schema(fn (): array => MoneyForm::bank()),
            $this->step('cancel', 'Hủy đề nghị', fn (): bool => Gate::allows(Permission::PreparePayouts), Status::open(), fn (MoneyOrder $order) => $service()->cancel($order), 'Đã hủy đề nghị')
                ->color('gray')->requiresConfirmation(),
            $this->step('reverse', 'Đảo', fn (MoneyOrder $record): bool => Gate::allows($record->kind->needsBankTransfer() ? Permission::RecordMoney : Permission::ApprovePayouts), [Status::DaXong],
                fn (MoneyOrder $order, array $data) => $service()->reverse($order, $data['reason']), 'Đã đảo')
                ->visible(fn (MoneyOrder $record): bool => $record->status === Status::DaXong && $record->amount > 0)
                ->color('danger')
                ->modalDescription(fn (MoneyOrder $record): string => $record->kind->needsBankTransfer()
                    ? 'Dùng khi ngân hàng trả lại tiền hoặc ghi nhầm. Đề nghị trở về chờ chuyển khoản.'
                    : 'Tiền cọc được ghi trả lại như trước khi trừ.')
                ->schema([Textarea::make('reason')->label('Lý do')->required()->maxLength(500)]),
            Action::make('statement')->label('Xem sao kê')->color('gray')
                ->visible(fn (MoneyOrder $record): bool => $record->statement_id !== null)
                ->url(fn (MoneyOrder $record): ?string => $record->statement_id ? StatementResource::getUrl('view', ['record' => $record->statement_id]) : null),
        ];
    }

    /** @param list<Status> $statuses */
    private function step(string $name, string $label, Closure $can, array $statuses, Closure $run, string $success): Action
    {
        return Action::make($name)->label($label)
            ->authorize($can)
            ->visible(fn (MoneyOrder $record): bool => in_array($record->status, $statuses, true))
            ->action(function (MoneyOrder $record, array $data, Action $action) use ($run, $success): void {
                BusinessAction::run($action, fn () => $run($record, $data), $success);
                $this->redirect(MoneyOrderResource::getUrl('view', ['record' => $record]), navigate: false);
            });
    }
}
