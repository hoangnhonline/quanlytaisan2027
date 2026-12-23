<?php

namespace App\Filament\Resources\LedgerTransactions;

use App\Enums\LedgerKind;
use App\Filament\Resources\LedgerTransactions\Pages\ListLedgerTransactions;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LedgerTransactionResource extends Resource
{
    protected static ?string $model = LedgerTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $modelLabel = 'giao dịch';

    protected static ?string $pluralModelLabel = 'sổ cái';

    protected static ?string $navigationLabel = 'Sổ cái';

    protected static ?int $navigationSort = 50;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'so-cai';

    public static function money(int $amount): string
    {
        return $amount === 0 ? '' : number_format($amount, 0, ',', '.').' đ';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('kind')->label('Nghiệp vụ'),
            TextEntry::make('occurred_at')->label('Ngày giao dịch')->dateTime('d/m/Y H:i'),
            TextEntry::make('owner.name')->label('Chủ nhà'),
            TextEntry::make('property.name')->label('Tài sản')->placeholder('—'),
            TextEntry::make('bank_ref')->label('Mã giao dịch ngân hàng')->placeholder('—'),
            TextEntry::make('creator.name')->label('Người ghi'),
            TextEntry::make('note')->label('Ghi chú')->placeholder('—'),
            TextEntry::make('reversal_of')->label('Đảo giao dịch số')->placeholder('—'),
            RepeatableEntry::make('entries')->label('Bút toán')->columnSpanFull()
                ->table([TableColumn::make('Tài khoản'), TableColumn::make('Nợ'), TableColumn::make('Có')])
                ->schema([
                    TextEntry::make('account')->label('Tài khoản'),
                    TextEntry::make('debit')->label('Nợ')->state(fn (LedgerEntry $record): string => self::money($record->debit)),
                    TextEntry::make('credit')->label('Có')->state(fn (LedgerEntry $record): string => self::money($record->credit)),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['owner', 'property', 'creator', 'entries', 'reversal']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('Số'),
                TextColumn::make('occurred_at')->label('Ngày')->dateTime('d/m/Y')->sortable(),
                TextColumn::make('kind')->label('Nghiệp vụ')
                    ->description(fn (LedgerTransaction $record): ?string => match (true) {
                        $record->reversal !== null => 'Đã đảo bởi số '.$record->reversal->id,
                        $record->reversal_of !== null => 'Đảo giao dịch số '.$record->reversal_of,
                        default => null,
                    }),
                TextColumn::make('owner.name')->label('Chủ nhà')->searchable(),
                TextColumn::make('property.name')->label('Tài sản')->placeholder('—')->searchable(),
                TextColumn::make('amount')->label('Số tiền')->alignEnd()
                    ->formatStateUsing(fn (int $state): string => self::money($state)),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Nghiệp vụ')->options(LedgerKind::class),
                SelectFilter::make('owner_id')->label('Chủ nhà')->relationship('owner', 'name')->searchable()->preload(),
                Filter::make('occurred_at')
                    ->schema([
                        DatePicker::make('from')->label('Từ ngày')->native(false)->displayFormat('d/m/Y')->placeholder('ngày/tháng/năm'),
                        DatePicker::make('until')->label('Đến ngày')->native(false)->displayFormat('d/m/Y')->placeholder('ngày/tháng/năm'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('occurred_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('occurred_at', '<=', $date))),
            ])
            ->recordActions([ViewAction::make()->modalHeading(fn (LedgerTransaction $record): string => 'Giao dịch số '.$record->id)]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLedgerTransactions::route('/')];
    }
}
