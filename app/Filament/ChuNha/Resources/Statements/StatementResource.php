<?php

namespace App\Filament\ChuNha\Resources\Statements;

use App\Enums\StatementStatus;
use App\Filament\Support\StatementView;
use App\Models\OwnerStatement;
use App\Settlement\StatementService;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StatementResource extends Resource
{
    protected static ?string $model = OwnerStatement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static ?string $modelLabel = 'sao kê';

    protected static ?string $pluralModelLabel = 'sao kê';

    protected static ?string $navigationLabel = 'Sao kê tháng';

    protected static ?int $navigationSort = 4;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'sao-ke';

    /** Chủ nhà chỉ thấy sao kê của mình, sau khi giám đốc đã duyệt. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('owner_id', auth()->user()->owner_id ?? 0)->where('status', StatementStatus::DaChot);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components(fn (OwnerStatement $record): array => StatementView::components($record, forOwner: true));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('payout'))
            ->defaultSort('period', 'desc')
            ->columns([
                TextColumn::make('period')->label('Tháng')->date('m/Y'),
                TextColumn::make('payout_line')->label('Công ty chuyển')->state(fn (OwnerStatement $record): ?string => StatementView::payout($record))->placeholder('—')->wrap(),
                TextColumn::make('closing_balance')->label('Tiền thuê cuối kỳ')->alignEnd()->visibleFrom('md')->formatStateUsing(fn (int $state): string => StatementService::money($state)),
            ])
            ->emptyStateHeading('Chưa có sao kê nào')
            ->emptyStateDescription('Công ty chốt sao kê mỗi tháng một lần. Khoản phát sinh xem ngay ở mục Thu chi.')
            ->recordActions([ViewAction::make()->label('Xem')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStatements::route('/'),
            'view' => Pages\ViewStatement::route('/{record}'),
        ];
    }
}
