<?php

namespace App\Filament\Resources\Leases;

use App\Billing\LeaseService;
use App\Enums\LeaseStatus;
use App\Enums\UnitStatus;
use App\Filament\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Invoices\RelationManagers\InvoicesRelationManager;
use App\Filament\Resources\Tenants\TenantResource;
use App\Filament\Support\Money;
use App\Models\Lease;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeaseResource extends Resource
{
    protected static ?string $model = Lease::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = 'hợp đồng';

    protected static ?string $pluralModelLabel = 'hợp đồng';

    protected static ?string $navigationLabel = 'Hợp đồng thuê';

    protected static ?int $navigationSort = 4;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'hop-dong';

    public static function form(Schema $schema): Schema
    {
        $date = fn (string $name): DatePicker => DatePicker::make($name)->native(false)->displayFormat('d/m/Y')->placeholder('ngày/tháng/năm');

        return $schema->columns(1)->components([
            Section::make('Bên thuê và thời hạn')->columns(2)->schema([
                Select::make('unit_id')->label('Phòng hoặc tài sản')->required()->searchable()
                    ->options(fn (): array => Unit::with('property.owner')->where('status', '!=', UnitStatus::Ngung)->get()
                        ->mapWithKeys(fn (Unit $unit): array => [$unit->id => "{$unit->property->name} / {$unit->name} ({$unit->property->owner->name})"])->all()),
                Select::make('tenant_id')->label('Khách thuê')->relationship('tenant', 'name')->required()->searchable()->preload()
                    ->createOptionForm(TenantResource::fields()),
                $date('start_date')->label('Ngày bắt đầu')->required()->live()
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('billing_from', $state)),
                $date('end_date')->label('Ngày kết thúc')->required()->after('start_date')
                    ->helperText('Ngày ở cuối cùng, ví dụ thuê 1 năm từ 01/01/2027 thì kết thúc 31/12/2027.'),
                $date('billing_from')->label('Lập hóa đơn từ ngày')->required()->afterOrEqual('start_date')->columnSpanFull()
                    ->helperText('Hợp đồng đã chạy từ trước: chọn ngày bắt đầu kỳ đầu tiên muốn thu trên hệ thống, để không tạo hóa đơn cho các kỳ cũ.'),
            ]),
            Section::make('Tiền')->columns(2)->description('Không sửa được sau khi lưu. Nhập sai thì hủy hợp đồng khi chưa thu tiền rồi lập lại.')->schema([
                Money::input('rent')->label('Tiền thuê mỗi tháng')->required()->minValue(1),
                Money::input('deposit')->label('Tiền cọc')->required()->default(0),
                TextInput::make('due_day')->label('Ngày thu hằng tháng')->integer()->minValue(1)->maxValue(31)->required()->default(5),
                Money::input('electricity_price')->label('Giá điện mỗi kWh')->required()->default(0)->maxValue(1_000_000)->live(onBlur: true)
                    ->helperText('Để 0 nếu khách tự trả cho điện lực.'),
                Money::input('water_price')->label('Giá nước mỗi m³')->required()->default(0)->maxValue(1_000_000)->live(onBlur: true)
                    ->helperText('Để 0 nếu khách tự trả.'),
                TextInput::make('electricity_start')->label('Chỉ số điện lúc bắt đầu tính')->integer()->minValue(0)->required()
                    ->visible(fn (Get $get): bool => (int) str_replace('.', '', (string) $get('electricity_price')) > 0),
                TextInput::make('water_start')->label('Chỉ số nước lúc bắt đầu tính')->integer()->minValue(0)->required()
                    ->visible(fn (Get $get): bool => (int) str_replace('.', '', (string) $get('water_price')) > 0),
                Repeater::make('rent_steps')->label('Lịch tăng giá')->columnSpanFull()->columns(2)->defaultItems(0)->addActionLabel('Thêm mốc tăng giá')
                    ->schema([
                        $date('from_date')->label('Từ ngày')->required()->helperText('Áp dụng cho kỳ bắt đầu từ ngày này trở đi.'),
                        Money::input('rent')->label('Tiền thuê mới')->required()->minValue(1),
                    ]),
                Textarea::make('note')->label('Ghi chú')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $money = fn (string $name, string $label): TextEntry => TextEntry::make($name)->label($label)->formatStateUsing(fn (int $state): string => Money::format($state));

        return $schema->columns(1)->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('status')->label('Trạng thái')->badge(),
                TextEntry::make('tenant.name')->label('Khách thuê'),
                TextEntry::make('unit.name')->label('Phòng')->formatStateUsing(fn (Lease $record): string => $record->unit->property->name.' / '.$record->unit->name),
                TextEntry::make('start_date')->label('Bắt đầu')->date('d/m/Y'),
                TextEntry::make('end_date')->label('Kết thúc')->date('d/m/Y'),
                TextEntry::make('ended_on')->label('Kết thúc sớm')->date('d/m/Y')->placeholder('—'),
                $money('rent', 'Tiền thuê mỗi tháng'),
                TextEntry::make('due_day')->label('Ngày thu')->prefix('Ngày '),
                TextEntry::make('rental_percent')->label('Tỷ lệ công ty, chốt khi lập')->suffix('%'),
                $money('electricity_price', 'Giá điện mỗi kWh'),
                $money('water_price', 'Giá nước mỗi m³'),
                TextEntry::make('steps')->label('Lịch tăng giá')->placeholder('Không có')
                    ->state(fn (Lease $record): array => $record->rentSteps->sortBy('from_date')->map(fn ($step): string => $step->from_date->format('d/m/Y').': '.Money::format($step->rent))->values()->all())
                    ->listWithLineBreaks(),
                $money('deposit', 'Tiền cọc theo hợp đồng'),
                TextEntry::make('deposit_held')->label('Tiền cọc đang giữ')
                    ->state(fn (Lease $record): string => Money::format(app(LeaseService::class)->depositHeld($record))),
                TextEntry::make('note')->label('Ghi chú')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tenant', 'unit.property.owner']))
            ->defaultSort('end_date')
            ->columns([
                TextColumn::make('tenant.name')->label('Khách thuê')->searchable()
                    ->description(fn (Lease $record): string => $record->code()),
                TextColumn::make('unit.property.name')->label('Tài sản')->searchable()
                    ->description(fn (Lease $record): string => $record->unit->name),
                TextColumn::make('rent')->label('Tiền thuê')->alignEnd()->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('end_date')->label('Hết hạn')->sortable()
                    ->state(fn (Lease $record): string => $record->lastDay()->format('d/m/Y'))
                    ->description(fn (Lease $record): ?string => $record->status === LeaseStatus::HieuLuc ? "Còn {$record->daysLeft()} ngày" : null)
                    ->color(fn (Lease $record): ?string => $record->status !== LeaseStatus::HieuLuc ? null : match (true) {
                        $record->daysLeft() <= 30 => 'danger',
                        $record->daysLeft() <= 90 => 'warning',
                        default => null,
                    }),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(LeaseStatus::class)->default(LeaseStatus::HieuLuc->value),
                Filter::make('expiring')->label('Hết hạn trong 90 ngày')->toggle()
                    ->query(fn (Builder $query): Builder => $query->where('status', LeaseStatus::HieuLuc)
                        ->whereRaw('COALESCE(ended_on, end_date) <= ?', [today()->addDays(90)->toDateString()])),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getRelations(): array
    {
        return [InvoicesRelationManager::class, DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeases::route('/'),
            'create' => Pages\CreateLease::route('/create'),
            'view' => Pages\ViewLease::route('/{record}'),
        ];
    }
}
