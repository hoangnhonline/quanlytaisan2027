<?php

namespace App\Filament\ChuNha\Resources\Repairs;

use App\Enums\RepairStatus;
use App\Filament\Support\Money;
use App\Filament\Support\RepairView;
use App\Models\RepairJob;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RepairResource extends Resource
{
    protected static ?string $model = RepairJob::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $modelLabel = 'việc sửa chữa';

    protected static ?string $pluralModelLabel = 'sửa chữa';

    protected static ?string $navigationLabel = 'Sửa chữa';

    protected static ?int $navigationSort = 5;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'sua-chua';

    /** Mọi truy vấn của cổng chủ nhà lọc theo owner_id của người đăng nhập. Bản đang soạn không hiện. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('property', fn (Builder $query) => $query->where('owner_id', auth()->user()->owner_id ?? 0))
            ->where(fn (Builder $query) => $query->where('status', '!=', RepairStatus::Nhap)->orWhereHas('approvals'));
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->whereIn('status', [RepairStatus::ChoDuyet, RepairStatus::ChoUng, RepairStatus::ChoDuyetThem])->count();

        return $count ? (string) $count : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components(fn (RepairJob $record): array => RepairView::components($record, forOwner: true));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('property'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label('Công việc')->wrap()
                    ->description(fn (RepairJob $record): string => $record->property->name.($record->is_emergency ? ', khẩn cấp' : '')),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('approved_amount')->label('Đã duyệt, gồm phí')->alignEnd()->visibleFrom('md')
                    ->state(fn (RepairJob $record): string => $record->approved_amount > 0 ? Money::format($record->withFee($record->approved_amount)) : '—'),
            ])
            ->emptyStateHeading('Chưa có việc sửa chữa nào')
            ->recordActions([ViewAction::make()->label('Xem')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRepairs::route('/'),
            'view' => Pages\ViewRepair::route('/{record}'),
        ];
    }
}
