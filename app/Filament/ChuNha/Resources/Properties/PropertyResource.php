<?php

namespace App\Filament\ChuNha\Resources\Properties;

use App\Enums\CommissionKind;
use App\Enums\UnitStatus;
use App\Filament\RelationManagers\CommissionRulesRelationManager;
use App\Filament\Support\Money;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Unit;
use App\Services\RateResolver;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PropertyResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $modelLabel = 'tài sản';

    protected static ?string $pluralModelLabel = 'tài sản';

    protected static ?string $navigationLabel = 'Tài sản';

    protected static ?int $navigationSort = 1;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'tai-san';

    /** Mọi truy vấn của cổng chủ nhà lọc theo owner_id của người đăng nhập. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('owner_id', auth()->user()->owner_id ?? 0);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components(function (Property $record): array {
            $record->load(['units', 'commissionRules', 'owner.commissionRules']);
            $leases = Lease::occupiedOn(today())->whereIn('unit_id', $record->units->modelKeys())->with(['tenant', 'rentSteps'])->get()->keyBy('unit_id');

            return [
                Section::make()->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                    TextEntry::make('type')->label('Loại hình')->badge(),
                    TextEntry::make('address')->label('Địa chỉ'),
                    TextEntry::make('area_m2')->label('Diện tích')->formatStateUsing(fn (string $state): string => self::area($state)),
                    TextEntry::make('desired_term_months')->label('Thời hạn muốn cho thuê')->placeholder('—')
                        ->formatStateUsing(fn (int $state): string => Property::TERMS[$state] ?? "{$state} tháng"),
                    TextEntry::make('status')->label('Trạng thái')->badge(),
                ]),
                Section::make('Tình trạng cho thuê')->schema([
                    View::make('filament.money-rows')->viewData(['rows' => $record->units->map(function (Unit $unit) use ($leases): array {
                        $lease = $leases->get($unit->id);

                        return $lease
                            ? ["{$unit->name} · {$lease->tenant->name}, đến {$lease->lastDay()->format('d/m/Y')}", Money::format($lease->rentOn(today())).'/tháng', false]
                            : [$unit->name, $unit->status->getLabel(), false];
                    })->all()]),
                ]),
                Section::make('Tỷ lệ công ty hưởng')->description('Áp dụng cho hợp đồng và phương án lập từ nay. Hợp đồng đã ký giữ tỷ lệ lúc ký.')->schema([
                    View::make('filament.money-rows')->viewData(['rows' => array_map(fn (CommissionKind $kind): array => [
                        $kind->getLabel(), ($rate = app(RateResolver::class)->find($record, $kind)) === null ? 'Chưa cài' : CommissionRulesRelationManager::format($rate), false,
                    ], CommissionKind::cases())]),
                ]),
            ];
        });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['units', 'units as rented_count' => fn (Builder $query) => $query->where('status', UnitStatus::DangThue)]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Tài sản')->description(fn (Property $record): string => $record->address)->wrap(),
                TextColumn::make('type')->label('Loại hình')->badge()->visibleFrom('md'),
                TextColumn::make('area_m2')->label('Diện tích')->visibleFrom('md')->formatStateUsing(fn (string $state): string => self::area($state)),
                TextColumn::make('rented')->label('Cho thuê')->badge()
                    ->state(fn (Property $record): string => match (true) {
                        $record->units_count > 1 => "{$record->rented_count}/{$record->units_count} phòng",
                        $record->rented_count > 0 => 'Đang thuê',
                        default => 'Đang trống',
                    })
                    ->color(fn (Property $record): string => $record->rented_count > 0 ? 'success' : 'warning'),
            ])
            ->emptyStateHeading('Chưa có tài sản nào')
            ->recordActions([ViewAction::make()->label('Xem')]);
    }

    private static function area(string $area): string
    {
        return rtrim(rtrim(number_format((float) $area, 2, ',', '.'), '0'), ',').' m²';
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProperties::route('/'),
            'view' => Pages\ViewProperty::route('/{record}'),
        ];
    }
}
