<?php

namespace App\Filament\RelationManagers;

use App\Enums\PropertyType;
use App\Enums\UnitStatus;
use App\Models\Unit;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class UnitsRelationManager extends RelationManager
{
    protected static string $relationship = 'units';

    protected static ?string $title = 'Phòng và đơn vị cho thuê';

    protected static ?string $modelLabel = 'phòng';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Tên phòng')->required()->maxLength(255)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('property_id', $this->getOwnerRecord()->getKey())),
            // "Đang thuê" do hợp đồng quyết định, không chọn tay.
            Select::make('status')->label('Trạng thái')->required()->default(UnitStatus::Trong)
                ->options([
                    UnitStatus::Trong->value => UnitStatus::Trong->getLabel(),
                    UnitStatus::Ngung->value => UnitStatus::Ngung->getLabel(),
                ])
                ->hidden(fn (?Unit $record): bool => $record?->status === UnitStatus::DangThue),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('name')->label('Tên'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->headerActions([
                CreateAction::make()->label('Thêm phòng')->modalHeading('Thêm phòng')
                    ->visible(fn (): bool => $this->getOwnerRecord()->type === PropertyType::NhaTro),
            ])
            ->recordActions([EditAction::make()]);
    }
}
