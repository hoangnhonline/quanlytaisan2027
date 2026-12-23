<?php

namespace App\Filament\ChuNha\Resources\Repairs\Pages;

use App\Enums\LedgerAccount;
use App\Enums\RepairStatus as Status;
use App\Filament\ChuNha\Resources\Repairs\RepairResource;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Ledger\Ledger;
use App\Models\RepairJob;
use App\Models\RepairOption;
use App\Repairs\RepairService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ViewRepair extends ViewRecord
{
    protected static string $resource = RepairResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->title;
    }

    protected function getHeaderActions(): array
    {
        $service = fn (): RepairService => app(RepairService::class);
        $extra = fn (RepairJob $job): string => Money::format($job->withFee($job->extra_amount) - $job->withFee($job->approved_amount));

        return [
            $this->decision('approve', 'Duyệt phương án', [Status::ChoDuyet], fn (RepairJob $job, array $data) => $service()->approve($job, (int) $data['option_id']), 'Đã duyệt. Công ty bắt đầu khi nhận đủ tiền ứng.')
                ->modalDescription('Sau khi duyệt, anh/chị ứng tiền thì công ty mới bắt đầu thi công.')
                ->modalSubmitActionLabel('Tôi đồng ý duyệt')
                ->schema(fn (RepairJob $record): array => [
                    Radio::make('option_id')->label('Chọn phương án')->required()
                        ->options($options = $record->currentOptions()->with('items')->get()->mapWithKeys(fn (RepairOption $option): array => [
                            $option->id => $option->label().', cần ứng '.Money::format($record->withFee($option->cost())),
                        ])->all())
                        ->default(count($options) === 1 ? array_key_first($options) : null),
                ]),
            $this->decision('requestChange', 'Yêu cầu chỉnh', [Status::ChoDuyet], fn (RepairJob $job, array $data) => $service()->requestChange($job, $data['note']), 'Đã gửi yêu cầu cho công ty')
                ->color('gray')
                ->schema([Textarea::make('note')->label('Anh/chị muốn chỉnh gì?')->required()->maxLength(1000)]),
            $this->fund('fundFromRent', 'Dùng tiền thuê đang giữ', LedgerAccount::OwnerRent),
            $this->fund('fundFromReserve', 'Dùng quỹ dự phòng', LedgerAccount::OwnerReserve),
            $this->decision('approveExtra', 'Duyệt chi thêm', [Status::ChoDuyetThem], fn (RepairJob $job) => $service()->decideExtra($job, true), 'Đã duyệt chi thêm')
                ->requiresConfirmation()
                ->modalDescription(fn (RepairJob $record): string => "Anh/chị đồng ý chi thêm và ứng thêm {$extra($record)}."),
            $this->decision('rejectExtra', 'Không duyệt', [Status::ChoDuyetThem], fn (RepairJob $job) => $service()->decideExtra($job, false), 'Đã báo công ty')
                ->color('gray')->requiresConfirmation()->modalDescription('Công ty chỉ được làm trong mức đã duyệt trước đó.'),
            $this->decision('keepSurplus', 'Giữ tiền dư cho lần sau', [Status::HoanThanh, Status::Huy], fn (RepairJob $job) => $service()->keepSurplus($job), 'Đã chuyển vào quỹ dự phòng')
                ->visible(fn (RepairJob $record): bool => in_array($record->status, [Status::HoanThanh, Status::Huy], true) && $service()->held($record) > 0)
                ->color('gray')->requiresConfirmation()
                ->modalDescription(fn (RepairJob $record): string => Money::format($service()->held($record)).' sẽ vào quỹ dự phòng của anh/chị. Không chọn thì công ty hoàn lại.'),
        ];
    }

    private function fund(string $name, string $label, LedgerAccount $account): Action
    {
        $available = fn (RepairJob $job): int => min(
            app(RepairService::class)->missingAdvance($job),
            app(Ledger::class)->balance($account, $job->property->owner),
        );

        return $this->decision($name, $label, [Status::ChoUng], fn (RepairJob $job, array $data) => app(RepairService::class)
            ->fundFrom($job, $account, (int) $data['amount'], $data['key']), 'Đã dùng để ứng tiền sửa chữa')
            ->visible(fn (RepairJob $record): bool => $record->status === Status::ChoUng && $available($record) > 0)
            ->modalDescription(fn (RepairJob $record): string => 'Còn phải ứng '.Money::format(app(RepairService::class)->missingAdvance($record))
                .'. Công ty đang giữ '.Money::format(app(Ledger::class)->balance($account, $record->property->owner)).' ở nguồn này.')
            ->schema(fn (RepairJob $record): array => [
                Hidden::make('key')->default(fn (): string => (string) Str::uuid()),
                Money::input('amount')->label('Số tiền dùng để ứng')->required()->minValue(1)->maxValue($available($record))->default($available($record)),
            ]);
    }

    /** @param list<Status> $statuses */
    private function decision(string $name, string $label, array $statuses, Closure $run, string $success): Action
    {
        return Action::make($name)->label($label)
            ->authorize(fn (RepairJob $record): bool => Gate::allows('decide', $record))
            ->visible(fn (RepairJob $record): bool => in_array($record->status, $statuses, true))
            ->action(function (RepairJob $record, array $data, Action $action) use ($run, $success): void {
                BusinessAction::run($action, fn () => $run($record, $data), $success);
                $this->redirect(RepairResource::getUrl('view', ['record' => $record]), navigate: false);
            });
    }
}
