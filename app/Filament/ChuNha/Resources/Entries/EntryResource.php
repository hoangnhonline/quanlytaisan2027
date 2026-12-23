<?php

namespace App\Filament\ChuNha\Resources\Entries;

use App\Enums\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Settlement\StatementService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EntryResource extends Resource
{
    protected static ?string $model = LedgerEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $modelLabel = 'khoản thu chi';

    protected static ?string $pluralModelLabel = 'thu chi';

    protected static ?string $navigationLabel = 'Thu chi';

    protected static ?int $navigationSort = 3;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'thu-chi';

    /** Chỉ các tài khoản sổ là tiền của chính chủ nhà đang đăng nhập. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('owner_id', auth()->user()->owner_id ?? 0)->whereIn('account', LedgerEntry::OWNER_ACCOUNTS);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['property', 'transaction.reversedTransaction'])
                ->orderByDesc(LedgerTransaction::select('occurred_at')->whereColumn('ledger_transactions.id', 'ledger_entries.transaction_id'))->orderByDesc('id'))
            ->columns([
                TextColumn::make('label')->label('Khoản')->wrap()
                    ->state(fn (LedgerEntry $record): string => $record->ownerLabel().($record->isReversal() ? ' (ghi đảo)' : ''))
                    ->description(fn (LedgerEntry $record): string => implode(' · ', array_filter([$record->transaction->occurred_at->format('d/m/Y'), $record->property?->name]))),
                TextColumn::make('account')->label('Nguồn tiền')->visibleFrom('md'),
                TextColumn::make('amount')->label('Số tiền')->alignEnd()
                    ->state(fn (LedgerEntry $record): string => StatementService::money($record->signed(), sign: true))
                    ->color(fn (LedgerEntry $record): string => $record->signed() > 0 ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('account')->label('Nguồn tiền')->options(collect(LedgerEntry::OWNER_ACCOUNTS)->mapWithKeys(fn (LedgerAccount $account): array => [$account->value => $account->getLabel()])->all()),
                SelectFilter::make('property_id')->label('Tài sản')->relationship('property', 'name', fn (Builder $query) => $query->where('owner_id', auth()->user()->owner_id ?? 0)),
                SelectFilter::make('month')->label('Tháng')
                    ->options(fn (): array => collect(range(0, 23))->mapWithKeys(fn (int $i): array => [($month = today()->startOfMonth()->subMonths($i))->toDateString() => $month->format('m/Y')])->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, string $month) => $query
                        ->whereHas('transaction', fn (Builder $query) => $query->where('occurred_at', '>=', $month)->where('occurred_at', '<', CarbonImmutable::parse($month)->addMonth())))),
            ])
            ->emptyStateHeading('Chưa có khoản thu chi nào');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEntries::route('/'),
        ];
    }
}
