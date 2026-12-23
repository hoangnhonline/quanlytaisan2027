<?php

namespace App\Filament\RelationManagers;

use App\Enums\CommissionKind;
use App\Models\Property;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CommissionRulesRelationManager extends RelationManager
{
    protected static string $relationship = 'commissionRules';

    protected static ?string $title = 'Tỷ lệ công ty hưởng';

    protected static ?string $modelLabel = 'tỷ lệ';

    private function isProperty(): bool
    {
        return $this->getOwnerRecord() instanceof Property;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('kind')->label('Loại')->options(CommissionKind::class)->required(),
            DatePicker::make('effective_from')->label('Hiệu lực từ')->native(false)->displayFormat('d/m/Y')->placeholder('ngày/tháng/năm')->default(today())->minDate(today())->required(),
            Toggle::make('inherit')->label('Quay về dùng tỷ lệ của chủ nhà')->live()->dehydrated(false)
                ->visible($this->isProperty()),
            TextInput::make('percent')->label('Tỷ lệ (%)')->numeric()->minValue(0)->maxValue(100)->step(0.01)
                ->rule('decimal:0,2')
                ->required()->hidden(fn (Get $get): bool => (bool) $get('inherit')),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description($this->isProperty()
                ? 'Tỷ lệ cài ở đây được ưu tiên. Loại nào chưa cài thì dùng tỷ lệ của chủ nhà.'
                : 'Áp dụng cho mọi tài sản của chủ nhà này, trừ tài sản đã cài riêng.')
            ->modifyQueryUsing(fn ($query) => $query->with('creator')->orderByDesc('effective_from')->orderByDesc('id'))
            ->columns([
                TextColumn::make('kind')->label('Loại')->badge(),
                TextColumn::make('percent')->label('Tỷ lệ')
                    ->formatStateUsing(fn (string $state): string => self::format($state))
                    ->placeholder('Theo chủ nhà'),
                TextColumn::make('effective_from')->label('Hiệu lực từ')->date('d/m/Y'),
                TextColumn::make('creator.name')->label('Người cài'),
                TextColumn::make('created_at')->label('Lúc')->dateTime('d/m/Y H:i'),
            ])
            ->emptyStateHeading('Chưa cài tỷ lệ')
            ->headerActions([
                CreateAction::make()->label('Cài tỷ lệ mới')->modalHeading('Cài tỷ lệ mới')->createAnother(false)
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'percent' => $data['percent'] ?? null, 'created_by' => auth()->id()]),
            ]);
    }

    public static function format(string $percent): string
    {
        return str_replace('.', ',', rtrim(rtrim($percent, '0'), '.')).'%';
    }
}
