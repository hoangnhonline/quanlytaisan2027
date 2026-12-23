<?php

namespace App\Filament\Resources\Repairs\Pages;

use App\Enums\Permission;
use App\Enums\RepairStatus as Status;
use App\Filament\Resources\Repairs\RepairResource;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Filament\Support\MoneyForm;
use App\Models\Document;
use App\Models\RepairJob;
use App\Repairs\RepairService;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;

class ViewRepair extends ViewRecord
{
    protected static string $resource = RepairResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->title;
    }

    #[On('repair-changed')]
    public function refreshJob(): void
    {
        $this->reload();
    }

    protected function getHeaderActions(): array
    {
        $service = fn (): RepairService => app(RepairService::class);

        return [
            $this->step('submit', 'Gửi chủ nhà duyệt', Permission::ProposeRepairs, [Status::Nhap], fn (RepairJob $job) => $service()->submit($job), 'Đã gửi chủ nhà')
                ->requiresConfirmation(),
            $this->step('withdraw', 'Rút lại để sửa', Permission::ProposeRepairs, [Status::ChoDuyet], fn (RepairJob $job) => $service()->withdraw($job), 'Đã rút phương án')
                ->color('gray')->requiresConfirmation(),
            $this->step('receiveAdvance', 'Nhận tiền ứng', Permission::RecordMoney, [Status::ChoUng], fn (RepairJob $job, array $data) => $service()
                ->receiveAdvance($job, (int) $data['amount'], CarbonImmutable::parse($data['paid_at']), $data['bank_ref'], $data['key']), 'Đã ghi nhận tiền ứng')
                ->schema(fn (RepairJob $record): array => MoneyForm::schema($service()->missingAdvance($record))),
            $this->step('start', 'Bắt đầu thi công', Permission::ProposeRepairs, [Status::SanSang], fn (RepairJob $job) => $service()->start($job), 'Đã bắt đầu thi công')
                ->requiresConfirmation(),
            $this->step('expense', 'Ghi khoản chi', Permission::RecordMoney, [Status::ThiCong], fn (RepairJob $job, array $data) => $service()
                ->addExpense($job, $data['vendor'], (int) $data['amount'], CarbonImmutable::parse($data['paid_at']), $data['bank_ref'],
                    ['path' => $data['receipt'], 'original_name' => $data['receipt_name'] ?? null], $data['key'], $data['note'] ?? null), 'Đã ghi khoản chi')
                ->modalDescription(fn (RepairJob $record): string => 'Còn được chi '.Money::format($service()->remainingBudget($record)).', chưa gồm phí quản lý.')
                ->schema(fn (): array => [
                    TextInput::make('vendor')->label('Nhà thầu hoặc nơi bán')->required()->maxLength(255),
                    ...MoneyForm::schema(),
                    FileUpload::make('receipt')->label('Hóa đơn, chứng từ')->required()
                        ->disk(Document::DISK)->directory('documents')->visibility('private')->storeFileNamesIn('receipt_name')
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])->maxSize(10240)
                        ->helperText('Chủ nhà xem được chứng từ này. PDF hoặc ảnh, tối đa 10 MB.'),
                    TextInput::make('note')->label('Ghi chú')->maxLength(500),
                ]),
            $this->step('extra', 'Xin duyệt chi thêm', Permission::ProposeRepairs, [Status::ThiCong], fn (RepairJob $job, array $data) => $service()
                ->requestExtra($job, (int) $data['total'], $data['reason']), 'Đã gửi chủ nhà')
                ->visible(fn (RepairJob $record): bool => $record->status === Status::ThiCong && ! $record->is_emergency)
                ->color('warning')
                ->schema(fn (RepairJob $record): array => [
                    Money::input('total')->label('Tổng tiền làm mới, chưa gồm phí')->required()->minValue($record->approved_amount + 1)
                        ->helperText('Đã duyệt '.Money::format($record->approved_amount).', đã chi '.Money::format($service()->spent($record)).'.'),
                    Textarea::make('reason')->label('Vì sao phát sinh')->required()->maxLength(1000),
                ]),
            $this->step('complete', 'Nghiệm thu', Permission::ProposeRepairs, [Status::ThiCong], fn (RepairJob $job) => $service()->complete($job), 'Đã nghiệm thu')
                ->color('success')->requiresConfirmation()
                ->modalDescription(fn (RepairJob $record): string => 'Thực chi '.Money::format($service()->spent($record)).', phí quản lý '
                    .Money::format($record->withFee($service()->spent($record)) - $service()->spent($record)).'. Sau khi nghiệm thu không ghi thêm khoản chi được.'),
            $this->step('refund', 'Hoàn tiền dư', Permission::RecordMoney, [Status::HoanThanh, Status::Huy], fn (RepairJob $job, array $data) => $service()
                ->refundSurplus($job, CarbonImmutable::parse($data['paid_at']), $data['bank_ref'], $data['key']), 'Đã ghi nhận hoàn tiền')
                ->visible(fn (RepairJob $record): bool => in_array($record->status, [Status::HoanThanh, Status::Huy], true) && $service()->held($record) > 0)
                ->modalDescription(fn (RepairJob $record): string => 'Hoàn toàn bộ '.Money::format($service()->held($record)).' cho chủ nhà.')
                ->schema(fn (): array => array_values(array_filter(MoneyForm::schema(), fn ($field): bool => $field->getName() !== 'amount'))),
            EditAction::make()->label('Chỉnh phương án'),
            $this->step('cancel', 'Hủy', Permission::ProposeRepairs, [Status::Nhap, Status::ChoDuyet, Status::YeuCauChinh, Status::ChoUng, Status::SanSang],
                fn (RepairJob $job) => $service()->cancel($job), 'Đã hủy')
                ->visible(fn (RepairJob $record): bool => $record->started_at === null && in_array($record->status, [Status::Nhap, Status::ChoDuyet, Status::YeuCauChinh, Status::ChoUng, Status::SanSang], true))
                ->color('danger')->requiresConfirmation()->modalDescription('Tiền chủ nhà đã ứng (nếu có) sẽ chờ hoàn lại.'),
        ];
    }

    /** @param list<Status> $statuses */
    private function step(string $name, string $label, Permission $permission, array $statuses, Closure $run, string $success): Action
    {
        return Action::make($name)->label($label)
            ->authorize(fn (): bool => Gate::allows($permission))
            ->visible(fn (RepairJob $record): bool => in_array($record->status, $statuses, true))
            ->action(function (RepairJob $record, array $data, Action $action) use ($run, $success): void {
                BusinessAction::run($action, fn () => $run($record, $data), $success);
                $this->reload();
            });
    }

    /** Nạp lại cả bản ghi lẫn quan hệ để số tiền trên trang luôn mới. */
    private function reload(): void
    {
        $this->redirect(RepairResource::getUrl('view', ['record' => $this->getRecord()]), navigate: false);
    }
}
