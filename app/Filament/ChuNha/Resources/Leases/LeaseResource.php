<?php

namespace App\Filament\ChuNha\Resources\Leases;

use App\Billing\LeaseService;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Filament\Support\Money;
use App\Models\Invoice;
use App\Models\Lease;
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

class LeaseResource extends Resource
{
    protected static ?string $model = Lease::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = 'hợp đồng';

    protected static ?string $pluralModelLabel = 'hợp đồng';

    protected static ?string $navigationLabel = 'Hợp đồng thuê';

    protected static ?int $navigationSort = 2;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'hop-dong';

    /** Mọi truy vấn của cổng chủ nhà lọc theo owner_id của người đăng nhập. Hợp đồng nhập sai đã hủy thì không hiện. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('status', '!=', LeaseStatus::Huy)
            ->whereHas('unit.property', fn (Builder $query) => $query->where('owner_id', auth()->user()->owner_id ?? 0));
    }

    /** Chỉ hiện tên khách. Số điện thoại và giấy tờ của khách là thông tin riêng, công ty giữ. */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components(function (Lease $record): array {
            $record->load(['tenant', 'unit.property', 'rentSteps']);
            $invoices = $record->invoices()->where('status', '!=', InvoiceStatus::Huy)->orderByDesc('period_start')->get();

            return [
                Section::make()->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                    TextEntry::make('status')->label('Trạng thái')->badge(),
                    TextEntry::make('tenant.name')->label('Khách thuê'),
                    TextEntry::make('place')->label('Tài sản')->state("{$record->unit->property->name} / {$record->unit->name}"),
                    TextEntry::make('start_date')->label('Bắt đầu')->date('d/m/Y'),
                    TextEntry::make('last_day')->label('Hết hạn')->state($record->lastDay()->format('d/m/Y')
                        .($record->status === LeaseStatus::HieuLuc ? ", còn {$record->daysLeft()} ngày" : '')),
                    TextEntry::make('rent_now')->label('Tiền thuê mỗi tháng')->state(Money::format($record->rentOn(today()))),
                    TextEntry::make('steps')->label('Lịch tăng giá')->placeholder('Không có')->listWithLineBreaks()
                        ->state($record->rentSteps->sortBy('from_date')->map(fn ($step): string => $step->from_date->format('d/m/Y').': '.Money::format($step->rent))->values()->all()),
                    TextEntry::make('rental_percent')->label('Hoa hồng công ty')->formatStateUsing(fn (string $state): string => str_replace('.', ',', (string) (float) $state).'%'),
                    TextEntry::make('deposit_held')->label('Tiền cọc công ty đang giữ')->state(Money::format(app(LeaseService::class)->depositHeld($record))),
                ]),
                Section::make('Các kỳ thu tiền')->description('Gồm tiền thuê và điện nước thu hộ.')->schema([
                    View::make('filament.money-rows')->viewData(['rows' => $invoices->map(fn (Invoice $invoice): array => [
                        "{$invoice->period_start->format('d/m/Y')} đến {$invoice->period_end->format('d/m/Y')} · ".self::state($invoice), Money::format($invoice->total), false,
                    ])->all() ?: [['Chưa có kỳ nào', '', false]]]),
                ]),
            ];
        });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tenant', 'unit.property', 'rentSteps'])->orderByRaw('status = ? DESC', [LeaseStatus::HieuLuc->value])->orderBy('end_date'))
            ->columns([
                TextColumn::make('tenant.name')->label('Khách thuê')->wrap()
                    ->description(fn (Lease $record): string => "{$record->unit->property->name} / {$record->unit->name}"),
                TextColumn::make('rent')->label('Tiền thuê')->alignEnd()->state(fn (Lease $record): string => Money::format($record->rentOn(today()))),
                TextColumn::make('end_date')->label('Hết hạn')->visibleFrom('md')->state(fn (Lease $record): string => $record->lastDay()->format('d/m/Y'))
                    ->description(fn (Lease $record): ?string => $record->status === LeaseStatus::HieuLuc ? "Còn {$record->daysLeft()} ngày" : null),
                TextColumn::make('status')->label('Trạng thái')->badge()->visibleFrom('md'),
            ])
            ->emptyStateHeading('Chưa có hợp đồng nào')
            ->recordActions([ViewAction::make()->label('Xem')]);
    }

    private static function state(Invoice $invoice): string
    {
        return match (true) {
            $invoice->isOverdue() => 'quá hạn, còn '.Money::format($invoice->remaining()),
            $invoice->status === InvoiceStatus::ThuMotPhan => 'còn '.Money::format($invoice->remaining()),
            $invoice->status === InvoiceStatus::ChoChiSo => 'đang tính điện nước',
            default => mb_strtolower($invoice->status->getLabel()),
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeases::route('/'),
            'view' => Pages\ViewLease::route('/{record}'),
        ];
    }
}
