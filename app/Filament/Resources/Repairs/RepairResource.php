<?php

namespace App\Filament\Resources\Repairs;

use App\Enums\RepairStatus;
use App\Filament\RelationManagers\DocumentsRelationManager;
use App\Filament\Support\Money;
use App\Filament\Support\RepairView;
use App\Models\Property;
use App\Models\RepairJob;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RepairResource extends Resource
{
    protected static ?string $model = RepairJob::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $modelLabel = 'phương án sửa chữa';

    protected static ?string $pluralModelLabel = 'sửa chữa';

    protected static ?string $navigationLabel = 'Sửa chữa';

    protected static ?int $navigationSort = 6;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'sua-chua';

    protected static ?string $recordTitleAttribute = 'title';

    /** Các ô mô tả việc, dùng cho cả phương án thường và việc khẩn cấp. */
    public static function jobFields(): array
    {
        return [
            Select::make('property_id')->label('Tài sản')->required()->searchable()->live()
                ->options(fn (): array => Property::with('owner')->orderBy('name')->get()->mapWithKeys(fn (Property $p): array => [$p->id => "{$p->name}, {$p->address} ({$p->owner->name})"])->all())
                ->afterStateUpdated(fn (Set $set) => $set('unit_id', null)),
            Select::make('unit_id')->label('Phòng')->placeholder('Toàn bộ tài sản')
                ->options(fn (Get $get): array => Unit::where('property_id', $get('property_id'))->orderBy('id')->pluck('name', 'id')->all()),
            TextInput::make('title')->label('Công việc')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('reason')->label('Vì sao cần sửa')->required()->maxLength(2000)->rows(3)->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Công việc')->columns(2)->schema(self::jobFields()),
            Repeater::make('options')->label('Phương án để chủ nhà chọn')->minItems(1)->maxItems(3)->defaultItems(1)
                ->addActionLabel('Thêm phương án')->reorderable(false)->columns(3)
                ->schema([
                    TextInput::make('name')->label('Tên phương án')->placeholder('Ví dụ: Sửa cơ bản')->required()->maxLength(255),
                    TextInput::make('days')->label('Số ngày làm')->integer()->minValue(1)->maxValue(1000)->required(),
                    Money::input('expected_rent')->label('Tiền thuê dự kiến sau sửa, mỗi tháng')->helperText('Bỏ trống nếu không đổi.'),
                    Repeater::make('items')->label('Hạng mục')->minItems(1)->defaultItems(1)->addActionLabel('Thêm hạng mục')
                        ->columns(2)->columnSpanFull()->reorderable(false)
                        ->schema([
                            TextInput::make('name')->label('Tên')->required()->maxLength(255),
                            Money::input('amount')->label('Số tiền')->required()->minValue(1),
                        ]),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components(fn (RepairJob $record): array => RepairView::components($record, forOwner: false));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['property.owner', 'unit']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label('Công việc')->searchable()
                    ->description(fn (RepairJob $record): ?string => $record->is_emergency ? 'Khẩn cấp' : null),
                TextColumn::make('property.name')->label('Tài sản')->searchable()
                    ->description(fn (RepairJob $record): string => $record->property->owner->name),
                TextColumn::make('approved_amount')->label('Đã duyệt, gồm phí')->alignEnd()
                    ->state(fn (RepairJob $record): string => $record->approved_amount > 0 ? Money::format($record->withFee($record->approved_amount)) : '—'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Trạng thái')->options(RepairStatus::class)->multiple()])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\ExpensesRelationManager::class, DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRepairs::route('/'),
            'create' => Pages\CreateRepair::route('/create'),
            'view' => Pages\ViewRepair::route('/{record}'),
            'edit' => Pages\EditRepair::route('/{record}/edit'),
        ];
    }
}
