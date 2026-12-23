<?php

namespace App\Filament\Resources\Invoices;

use App\Billing\InvoiceService;
use App\Enums\InvoiceStatus;
use App\Enums\MeterKind;
use App\Enums\Permission;
use App\Filament\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Invoices\RelationManagers\PaymentsRelationManager;
use App\Filament\Support\BusinessAction;
use App\Filament\Support\Money;
use App\Filament\Support\MoneyForm;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\MeterReading;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $modelLabel = 'hóa đơn';

    protected static ?string $pluralModelLabel = 'hóa đơn';

    protected static ?string $navigationLabel = 'Hóa đơn, thu tiền';

    protected static ?int $navigationSort = 5;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'hoa-don';

    public static function readingsAction(): Action
    {
        return Action::make('readings')
            ->label(fn (Invoice $record): string => $record->status === InvoiceStatus::ChoChiSo ? 'Nhập chỉ số' : 'Sửa chỉ số')
            ->icon(Heroicon::OutlinedBolt)->color('warning')
            ->authorize(fn (): bool => Gate::allows(Permission::ManageLeases))
            ->visible(fn (Invoice $record): bool => $record->paid === 0
                && in_array($record->status, [InvoiceStatus::ChoChiSo, InvoiceStatus::ChoThu], true)
                && $record->lease->meters() !== [])
            ->modalHeading(fn (Invoice $record): string => 'Chỉ số điện nước, '.$record->code())
            ->schema(fn (Invoice $record): array => array_map(function (MeterKind $kind) use ($record): TextInput {
                $old = app(InvoiceService::class)->previousReading($record, $kind);

                return TextInput::make($kind->value)->label('Chỉ số '.mb_strtolower($kind->getLabel()).' mới')->integer()->required()->minValue($old)
                    ->default($record->readings->firstWhere('kind', $kind)?->new_value)
                    ->helperText('Chỉ số cũ: '.number_format($old, 0, ',', '.'));
            }, $record->lease->meters()))
            ->action(function (Invoice $record, array $data, Action $action, $livewire): void {
                BusinessAction::run($action, fn () => app(InvoiceService::class)->enterReadings($record, array_map(intval(...), $data)), 'Đã lưu chỉ số và tính tiền');
                $record->refresh();
                $livewire->dispatch('invoice-changed');
            });
    }

    public static function paymentAction(): Action
    {
        return Action::make('pay')->label('Ghi nhận thu')->icon(Heroicon::OutlinedBanknotes)
            ->authorize(fn (): bool => Gate::allows(Permission::RecordMoney))
            ->visible(fn (Invoice $record): bool => in_array($record->status, [InvoiceStatus::ChoThu, InvoiceStatus::ThuMotPhan], true))
            ->modalHeading(fn (Invoice $record): string => 'Ghi nhận thu, '.$record->code())
            ->modalDescription('Khách trả thiếu thì trừ điện nước trước, phần còn lại tính vào tiền thuê.')
            ->schema(fn (Invoice $record): array => MoneyForm::schema($record->remaining()))
            ->action(function (Invoice $record, array $data, Action $action, $livewire): void {
                BusinessAction::run($action, fn () => app(InvoiceService::class)
                    ->recordPayment($record, (int) $data['amount'], CarbonImmutable::parse($data['paid_at']), $data['bank_ref'], $data['key']), 'Đã ghi nhận tiền thu');
                $record->refresh();
                $livewire->dispatch('invoice-changed');
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        $money = fn (string $name, string $label): TextEntry => TextEntry::make($name)->label($label)->formatStateUsing(fn (int $state): string => Money::format($state));

        return $schema->columns(1)->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('status')->label('Trạng thái')->badge(),
                TextEntry::make('lease.tenant.name')->label('Khách thuê'),
                TextEntry::make('unit')->label('Phòng')->state(fn (Invoice $record): string => $record->lease->unit->property->name.' / '.$record->lease->unit->name),
                TextEntry::make('period_start')->label('Kỳ')->state(fn (Invoice $record): string => $record->period_start->format('d/m/Y').' đến '.$record->period_end->format('d/m/Y')),
                TextEntry::make('due_date')->label('Hạn thu')->date('d/m/Y')->color(fn (Invoice $record): ?string => $record->isOverdue() ? 'danger' : null),
                TextEntry::make('code')->label('Nội dung chuyển khoản')->state(fn (Invoice $record): string => $record->code())->copyable(),
                $money('total', 'Tổng tiền'),
                $money('paid', 'Đã thu'),
                TextEntry::make('remaining')->label('Còn phải thu')->state(fn (Invoice $record): string => Money::format($record->remaining()))->weight('bold'),
            ]),
            RepeatableEntry::make('lines')->label('Chi tiết')
                ->table([TableColumn::make('Khoản'), TableColumn::make('Chỉ số'), TableColumn::make('Số lượng'), TableColumn::make('Đơn giá'), TableColumn::make('Thành tiền')])
                ->schema([
                    TextEntry::make('kind')->label('Khoản'),
                    TextEntry::make('reading')->label('Chỉ số')->state(fn (InvoiceLine $record, $livewire): string => ($reading = self::reading($record)) ? "{$reading->old_value} → {$reading->new_value}" : ''),
                    TextEntry::make('quantity')->label('Số lượng'),
                    $money('unit_price', 'Đơn giá'),
                    $money('amount', 'Thành tiền'),
                ]),
        ]);
    }

    private static function reading(InvoiceLine $line): ?MeterReading
    {
        return MeterReading::where('invoice_id', $line->invoice_id)->where('kind', $line->kind->value)->first();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['lease.tenant', 'lease.unit.property', 'readings']))
            ->defaultSort('due_date', 'desc')
            ->columns([
                TextColumn::make('id')->label('Hóa đơn')->state(fn (Invoice $record): string => $record->code())
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('invoices.id', (int) preg_replace('/\D/', '', $search))),
                TextColumn::make('lease.tenant.name')->label('Khách thuê')->searchable()
                    ->description(fn (Invoice $record): string => $record->lease->unit->property->name.' / '.$record->lease->unit->name),
                TextColumn::make('due_date')->label('Hạn thu')->date('d/m/Y')->sortable()
                    ->color(fn (Invoice $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (Invoice $record): ?string => $record->isOverdue() ? 'Quá hạn '.(int) $record->due_date->diffInDays(today()).' ngày' : null),
                TextColumn::make('total')->label('Tổng tiền')->alignEnd()->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->description(fn (Invoice $record): ?string => $record->paid > 0 && $record->remaining() > 0 ? 'Còn '.Money::format($record->remaining()) : null),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(InvoiceStatus::class),
                Filter::make('overdue')->label('Quá hạn')->toggle()->query(fn (Builder $query): Builder => $query->overdue()),
            ])
            ->recordActions([self::readingsAction(), self::paymentAction(), ViewAction::make()]);
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class, DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'view' => Pages\ViewInvoice::route('/{record}'),
        ];
    }
}
