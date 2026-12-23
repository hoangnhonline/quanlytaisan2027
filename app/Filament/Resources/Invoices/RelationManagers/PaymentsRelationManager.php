<?php

namespace App\Filament\Resources\Invoices\RelationManagers;

use App\Billing\InvoiceService;
use App\Enums\Permission;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Models\Payment;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Các lần khách trả';

    protected static ?string $modelLabel = 'khoản thu';

    protected $listeners = ['invoice-changed' => '$refresh'];

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        $money = fn (string $name, string $label): TextColumn => TextColumn::make($name)->label($label)->alignEnd()->formatStateUsing(fn (int $state): string => Money::format($state));

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('creator')->latest('id'))
            ->columns([
                TextColumn::make('paid_at')->label('Ngày')->date('d/m/Y'),
                $money('amount', 'Số tiền'),
                $money('utility_amount', 'Điện nước'),
                $money('rent_amount', 'Tiền thuê'),
                $money('fee_amount', 'Hoa hồng'),
                TextColumn::make('bank_ref')->label('Mã ngân hàng')
                    ->description(fn (Payment $record): ?string => $record->reversed_at ? 'Đã đảo: '.$record->reverse_reason : null),
                TextColumn::make('creator.name')->label('Người ghi'),
            ])
            ->emptyStateHeading('Chưa thu khoản nào')
            ->recordActions([
                Action::make('reverse')->label('Đảo')->color('danger')
                    ->authorize(fn (): bool => Gate::allows(Permission::RecordMoney))
                    ->visible(fn (Payment $record): bool => $record->reversed_at === null)
                    ->modalHeading('Đảo khoản thu ghi nhầm')
                    ->modalDescription('Sổ cái ghi bút toán ngược, hóa đơn trở lại còn nợ. Khoản cũ vẫn lưu để đối chiếu.')
                    ->schema([Textarea::make('reason')->label('Lý do')->required()->maxLength(500)])
                    ->action(function (Payment $record, array $data, Action $action): void {
                        BusinessAction::run($action, fn () => app(InvoiceService::class)->reversePayment($record, $data['reason']), 'Đã đảo khoản thu');
                        $this->dispatch('invoice-changed');
                    }),
            ]);
    }
}
