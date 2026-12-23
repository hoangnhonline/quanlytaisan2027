<?php

namespace App\Filament\Resources\Tenants;

use App\Filament\RelationManagers\DocumentsRelationManager;
use App\Models\Tenant;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $modelLabel = 'khách thuê';

    protected static ?string $pluralModelLabel = 'khách thuê';

    protected static ?string $navigationLabel = 'Khách thuê';

    protected static ?int $navigationSort = 3;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'khach-thue';

    protected static ?string $recordTitleAttribute = 'name';

    /** @return array<\Filament\Schemas\Components\Component> */
    public static function fields(): array
    {
        return [
            TextInput::make('name')->label('Tên khách hoặc công ty')->required()->maxLength(255),
            TextInput::make('phone')->label('Điện thoại')->tel()->maxLength(30),
            TextInput::make('email')->label('Email')->email()->maxLength(255),
            Textarea::make('note')->label('Ghi chú')->rows(2),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::fields());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Tên')->searchable()->sortable(),
                TextColumn::make('phone')->label('Điện thoại')->placeholder('—')->searchable(),
                TextColumn::make('leases_count')->label('Số hợp đồng')->counts('leases'),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTenants::route('/'),
            'create' => Pages\CreateTenant::route('/create'),
            'view' => Pages\ViewTenant::route('/{record}'),
            'edit' => Pages\EditTenant::route('/{record}/edit'),
        ];
    }
}
