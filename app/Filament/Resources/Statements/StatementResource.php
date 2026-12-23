<?php

namespace App\Filament\Resources\Statements;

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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StatementResource extends Resource
{
    protected static ?string $model = OwnerStatement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static ?string $modelLabel = 'sao kê';

    protected static ?string $pluralModelLabel = 'đối soát chủ nhà';

    protected static ?string $navigationLabel = 'Đối soát chủ nhà';

    protected static ?int $navigationSort = 7;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'doi-soat';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components(fn (OwnerStatement $record): array => StatementView::components($record, forOwner: false));
    }

    public static function table(Table $table): Table
    {
        $money = fn (string $name, string $label): TextColumn => TextColumn::make($name)->label($label)->alignEnd()->formatStateUsing(fn (int $state): string => StatementService::money($state));

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['owner', 'payout'])->orderByDesc('period')->orderBy('owner_id'))
            ->columns([
                TextColumn::make('period')->label('Kỳ')->date('m/Y'),
                TextColumn::make('owner.name')->label('Chủ nhà')->searchable(),
                $money('opening_balance', 'Đầu kỳ'),
                $money('closing_balance', 'Cuối kỳ'),
                TextColumn::make('payout_line')->label('Chuyển cho chủ nhà')->state(fn (OwnerStatement $record): ?string => StatementView::payout($record))->placeholder('—')->wrap(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(StatementStatus::class),
                SelectFilter::make('owner_id')->label('Chủ nhà')->relationship('owner', 'name')->searchable()->preload(),
            ])
            ->emptyStateHeading('Chưa có sao kê nào')
            ->emptyStateDescription('Bấm "Lập sao kê tháng" để gom thu chi của từng chủ nhà.')
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStatements::route('/'), 'view' => Pages\ViewStatement::route('/{record}')];
    }
}
