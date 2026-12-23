<?php

namespace App\Filament\Resources\MoneyOrders;

use App\Enums\MoneyOrderKind;
use App\Enums\MoneyOrderStatus;
use App\Enums\Permission;
use App\Filament\Support\Money;
use App\Models\MoneyOrder;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class MoneyOrderResource extends Resource
{
    protected static ?string $model = MoneyOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?string $modelLabel = 'đề nghị';

    protected static ?string $pluralModelLabel = 'duyệt chi';

    protected static ?string $navigationLabel = 'Duyệt chi';

    protected static ?int $navigationSort = 8;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'duyet-chi';

    /** Số việc đang chờ chính người này: giám đốc chờ duyệt, kế toán chờ chuyển khoản. */
    public static function getNavigationBadge(): ?string
    {
        $count = MoneyOrder::where('status', Gate::allows(Permission::ApprovePayouts) ? MoneyOrderStatus::ChoDuyet : MoneyOrderStatus::DaDuyet)->count();

        return $count ? (string) $count : null;
    }

    /** Khoản này liên quan tới gì. */
    public static function subject(MoneyOrder $order): string
    {
        return implode(', ', array_filter([
            $order->owner?->name,
            $order->statement ? 'kỳ '.$order->statement->month() : null,
            $order->lease ? "hợp đồng {$order->lease->code()} của {$order->lease->tenant->name}" : null,
            $order->invoice ? 'hóa đơn '.$order->invoice->code() : null,
        ])) ?: 'Hoa hồng công ty đã ghi nhận';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                TextEntry::make('kind')->label('Loại')->badge(),
                TextEntry::make('status')->label('Trạng thái')->badge(),
                TextEntry::make('amount')->label('Số tiền')->weight('bold')
                    ->formatStateUsing(fn (int $state): string => $state === 0 ? 'Chốt kỳ, không chuyển tiền' : Money::format($state)),
                TextEntry::make('subject')->label('Liên quan')->state(fn (MoneyOrder $record): string => self::subject($record))->columnSpanFull(),
                TextEntry::make('reason')->label('Lý do, ghi chú')->placeholder('—')->columnSpanFull(),
                TextEntry::make('account')->label('Tài khoản nhận tiền của chủ nhà')->placeholder('Chưa nhập')->columnSpanFull()
                    ->state(fn (MoneyOrder $record): ?string => $record->owner?->bank_account)
                    ->visible(fn (MoneyOrder $record): bool => $record->kind === MoneyOrderKind::ChuyenChuNha && Gate::allows(Permission::ViewBankAccounts)),
                TextEntry::make('preparer.name')->label('Người lập')->belowContent(fn (MoneyOrder $record): string => $record->created_at->format('d/m/Y H:i')),
                TextEntry::make('decider.name')->label('Người duyệt')->placeholder('—')->belowContent(fn (MoneyOrder $record): ?string => $record->decided_at?->format('d/m/Y H:i')),
                TextEntry::make('decision_note')->label('Lý do không duyệt')->visible(fn (MoneyOrder $record): bool => $record->decision_note !== null),
                TextEntry::make('bank_ref')->label('Mã giao dịch ngân hàng')->placeholder('—')->belowContent(fn (MoneyOrder $record): ?string => $record->paid_at?->format('d/m/Y')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['owner', 'statement', 'lease.tenant', 'invoice', 'preparer']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Ngày lập')->date('d/m/Y'),
                TextColumn::make('kind')->label('Đề nghị')->description(fn (MoneyOrder $record): string => self::subject($record))->wrap(),
                TextColumn::make('amount')->label('Số tiền')->alignEnd()->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('preparer.name')->label('Người lập')->visibleFrom('lg'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(MoneyOrderStatus::class)->multiple(),
                SelectFilter::make('kind')->label('Loại')->options(MoneyOrderKind::class),
            ])
            ->emptyStateHeading('Chưa có đề nghị nào')
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListMoneyOrders::route('/'), 'view' => Pages\ViewMoneyOrder::route('/{record}')];
    }
}
