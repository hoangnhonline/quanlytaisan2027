<?php

namespace App\Filament\Resources\Properties;

use App\Enums\CommissionKind;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Filament\RelationManagers\CommissionRulesRelationManager;
use App\Filament\RelationManagers\DocumentsRelationManager;
use App\Filament\RelationManagers\UnitsRelationManager;
use App\Models\Property;
use App\Services\RateResolver;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PropertyResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $modelLabel = 'tài sản';

    protected static ?string $pluralModelLabel = 'tài sản';

    protected static ?string $navigationLabel = 'Tài sản';

    protected static ?int $navigationSort = 2;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'tai-san';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Thông tin tài sản')->columns(2)->schema([
                Select::make('owner_id')->label('Chủ nhà')->relationship('owner', 'name')
                    ->searchable()->preload()->required()
                    ->disabledOn('edit')
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Không đổi chủ nhà của tài sản đã lập, để giữ đúng lịch sử thu chi.' : null),
                Select::make('type')->label('Loại hình')->options(PropertyType::class)->required()->live()
                    ->disabledOn('edit'),
                TextInput::make('name')->label('Tên tài sản')->required()->maxLength(255),
                TextInput::make('address')->label('Địa chỉ')->required()->maxLength(255),
                TextInput::make('area_m2')->label('Diện tích (m²)')->numeric()->minValue(0.01)->maxValue(99999999)->required(),
                Select::make('desired_term_months')->label('Thời hạn muốn cho thuê')->options(Property::TERMS),
                Select::make('status')->label('Trạng thái')->options(PropertyStatus::class)
                    ->default(PropertyStatus::DangQuanLy)->required(),
                TextInput::make('rooms')->label('Số phòng')->integer()->minValue(1)->maxValue(200)->required()
                    ->helperText('Hệ thống tạo sẵn Phòng 1, Phòng 2… Đổi tên được sau khi lưu.')
                    ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && $get('type') === PropertyType::NhaTro),
                Textarea::make('note')->label('Ghi chú')->rows(3)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['commissionRules', 'owner.commissionRules']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Tài sản')->description(fn (Property $record): string => $record->address)
                    ->searchable(['name', 'address'])->sortable(),
                TextColumn::make('owner.name')->label('Chủ nhà')->searchable(),
                TextColumn::make('type')->label('Loại hình')->badge(),
                TextColumn::make('area_m2')->label('Diện tích')->formatStateUsing(fn (string $state): string => rtrim(rtrim(number_format((float) $state, 2, ',', '.'), '0'), ',').' m²'),
                TextColumn::make('rates')->label('Thuê / Sửa / Bán')
                    ->state(fn (Property $record): string => collect(CommissionKind::cases())
                        ->map(fn (CommissionKind $kind): string => ($rate = app(RateResolver::class)->find($record, $kind)) === null
                            ? 'chưa cài'
                            : CommissionRulesRelationManager::format($rate))
                        ->join(' / ')),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([
                SelectFilter::make('owner_id')->label('Chủ nhà')->relationship('owner', 'name')->searchable()->preload(),
                SelectFilter::make('type')->label('Loại hình')->options(PropertyType::class),
                SelectFilter::make('status')->label('Trạng thái')->options(PropertyStatus::class),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [UnitsRelationManager::class, CommissionRulesRelationManager::class, DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProperties::route('/'),
            'create' => Pages\CreateProperty::route('/create'),
            'view' => Pages\ViewProperty::route('/{record}'),
            'edit' => Pages\EditProperty::route('/{record}/edit'),
        ];
    }
}
