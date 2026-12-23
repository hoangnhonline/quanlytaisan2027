<?php

namespace App\Filament\Resources\Leases\Pages;

use App\Billing\LeaseService;
use App\Enums\LeaseStatus;
use App\Enums\Permission;
use App\Filament\Resources\Leases\LeaseResource;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Filament\Support\MoneyForm;
use App\Models\Invoice;
use App\Models\Lease;
use App\Settlement\MoneyOrderService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewLease extends ViewRecord
{
    protected static string $resource = LeaseResource::class;

    public function getTitle(): string
    {
        return 'Hợp đồng '.$this->getRecord()->code();
    }

    protected function getHeaderActions(): array
    {
        $active = fn (Lease $record): bool => $record->status === LeaseStatus::HieuLuc;
        $canRecordMoney = fn (): bool => Gate::allows(Permission::RecordMoney);
        $canManage = fn (): bool => Gate::allows(Permission::ManageLeases);

        return [
            Action::make('receiveDeposit')->label('Thu cọc')
                ->authorize($canRecordMoney)
                ->visible(fn (Lease $record): bool => $active($record) && $this->depositHeld() < $record->deposit)
                ->schema(fn (Lease $record): array => MoneyForm::schema($record->deposit - $this->depositHeld()))
                ->action(fn (Lease $record, array $data, Action $action) => BusinessAction::run($action, fn () => app(LeaseService::class)
                    ->receiveDeposit($record, (int) $data['amount'], CarbonImmutable::parse($data['paid_at']), $data['bank_ref'], $data['key']), 'Đã ghi nhận tiền cọc')),
            Action::make('refundDeposit')->label('Hoàn cọc')->color('gray')
                ->authorize($canRecordMoney)
                ->visible(fn (): bool => $this->depositHeld() > 0)
                ->schema(fn (): array => MoneyForm::schema($this->depositHeld()))
                ->action(fn (Lease $record, array $data, Action $action) => BusinessAction::run($action, fn () => app(LeaseService::class)
                    ->refundDeposit($record, (int) $data['amount'], CarbonImmutable::parse($data['paid_at']), $data['bank_ref'], $data['key']), 'Đã ghi nhận hoàn cọc')),
            Action::make('deductDeposit')->label('Trừ cọc')->color('gray')
                ->authorize(fn (): bool => Gate::allows(Permission::PreparePayouts))
                ->visible(fn (Lease $record): bool => app(MoneyOrderService::class)->deductible($record) > 0)
                ->modalHeading('Đề nghị trừ tiền cọc')
                ->modalDescription('Giám đốc duyệt xong thì hệ thống mới trừ.')
                ->schema(fn (Lease $record): array => [
                    Select::make('invoice_id')->label('Trừ vào')->placeholder('Bồi thường hư hỏng cho chủ nhà')
                        ->options($record->invoices()->unpaid()->orderBy('period_start')->get()->mapWithKeys(fn (Invoice $invoice): array => [
                            $invoice->id => "Hóa đơn {$invoice->code()}, còn nợ ".Money::format($invoice->remaining()),
                        ])->all())
                        ->helperText('Trừ vào hóa đơn thì tính hoa hồng như khách trả tiền thuê. Bồi thường thì chủ nhà nhận đủ.'),
                    Money::input('amount')->label('Số tiền')->required()->minValue(1)->maxValue($max = app(MoneyOrderService::class)->deductible($record))
                        ->helperText('Tối đa '.Money::format($max)),
                    Textarea::make('reason')->label('Lý do')->required()->maxLength(500),
                ])
                ->action(fn (Lease $record, array $data, Action $action) => BusinessAction::run($action, fn () => app(MoneyOrderService::class)
                    ->requestDeduction($record, (int) $data['amount'], $data['reason'], $record->invoices()->find($data['invoice_id'] ?? null)), 'Đã gửi giám đốc duyệt')),
            Action::make('end')->label('Kết thúc sớm')->color('warning')
                ->authorize($canManage)->visible($active)
                ->schema([
                    DatePicker::make('last_day')->label('Ngày ở cuối cùng')->native(false)->displayFormat('d/m/Y')->placeholder('ngày/tháng/năm')->required()->default(today())
                        ->helperText('Kỳ cuối chưa thu tiền được tính lại theo số ngày ở. Kỳ đã thu đủ giữ nguyên, không tự hoàn tiền.'),
                ])
                ->action(fn (Lease $record, array $data, Action $action) => BusinessAction::run($action, fn () => app(LeaseService::class)
                    ->end($record, CarbonImmutable::parse($data['last_day'])), 'Đã cập nhật ngày kết thúc')),
            Action::make('cancel')->label('Hủy hợp đồng')->color('danger')->requiresConfirmation()
                ->modalDescription('Chỉ dùng khi nhập sai và chưa phát sinh tiền.')
                ->authorize($canManage)->visible($active)
                ->action(fn (Lease $record, Action $action) => BusinessAction::run($action, fn () => app(LeaseService::class)->cancel($record), 'Đã hủy hợp đồng')),
        ];
    }

    private function depositHeld(): int
    {
        return app(LeaseService::class)->depositHeld($this->getRecord());
    }
}
