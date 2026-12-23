<?php

namespace App\Filament\Resources\AuditLogs;

use App\Enums\AuditAction;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'nhật ký';

    protected static ?string $pluralModelLabel = 'nhật ký';

    protected static ?string $navigationLabel = 'Nhật ký';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 91;

    protected static ?string $slug = 'nhat-ky';

    private const SUBJECTS = [
        'user' => 'Tài khoản', 'owner' => 'Chủ nhà', 'property' => 'Tài sản',
        'unit' => 'Phòng/đơn vị', 'commission_rule' => 'Tỷ lệ', 'document' => 'Giấy tờ',
        'ledger_transaction' => 'Sổ cái', 'tenant' => 'Khách thuê', 'lease' => 'Hợp đồng', 'invoice' => 'Hóa đơn', 'payment' => 'Thanh toán',
        'repair_job' => 'Sửa chữa', 'repair_expense' => 'Chi sửa chữa',
    ];

    private const FIELDS = [
        'id' => 'Mã', 'name' => 'Họ tên', 'email' => 'Email', 'phone' => 'Điện thoại', 'role' => 'Vai trò',
        'owner_id' => 'Mã chủ nhà', 'is_active' => 'Hoạt động', 'password' => 'Mật khẩu',
        'residence' => 'Đang ở', 'bank_account' => 'Tài khoản nhận tiền',
        'type' => 'Loại hình', 'address' => 'Địa chỉ', 'area_m2' => 'Diện tích (m²)',
        'desired_term_months' => 'Thời hạn muốn cho thuê (tháng)', 'status' => 'Trạng thái', 'note' => 'Ghi chú',
        'property_id' => 'Mã tài sản', 'kind' => 'Loại', 'percent' => 'Tỷ lệ (%)', 'effective_from' => 'Hiệu lực từ',
        'created_by' => 'Mã người tạo', 'title' => 'Tên giấy tờ', 'path' => 'Tệp', 'original_name' => 'Tên tệp gốc',
        'expires_at' => 'Hết hạn', 'uploaded_by' => 'Mã người tải lên',
        'documentable_type' => 'Thuộc loại', 'documentable_id' => 'Thuộc mã',
        'amount' => 'Số tiền', 'idempotency_key' => 'Khóa chống trùng', 'source_type' => 'Loại chứng từ', 'source_id' => 'Mã chứng từ',
        'reversal_of' => 'Đảo giao dịch số', 'bank_ref' => 'Mã giao dịch ngân hàng', 'occurred_at' => 'Ngày giao dịch',
        'unit_id' => 'Mã phòng', 'tenant_id' => 'Mã khách thuê', 'start_date' => 'Bắt đầu', 'end_date' => 'Kết thúc', 'ended_on' => 'Kết thúc sớm',
        'billing_from' => 'Thu tiền từ', 'rent' => 'Tiền thuê', 'deposit' => 'Tiền cọc', 'due_day' => 'Ngày thu', 'rental_percent' => 'Tỷ lệ cho thuê (%)',
        'electricity_price' => 'Giá điện', 'water_price' => 'Giá nước', 'electricity_start' => 'Số điện đầu', 'water_start' => 'Số nước đầu',
        'lease_id' => 'Mã hợp đồng', 'period_start' => 'Từ ngày', 'period_end' => 'Đến ngày', 'due_date' => 'Hạn thu', 'total' => 'Tổng tiền', 'paid' => 'Đã thu',
        'invoice_id' => 'Mã hóa đơn', 'paid_at' => 'Ngày trả', 'reversed_at' => 'Đảo lúc', 'reverse_reason' => 'Lý do đảo',
        'reserve_limit' => 'Hạn mức chi khẩn cấp', 'reason' => 'Lý do', 'is_emergency' => 'Khẩn cấp', 'version' => 'Bản số', 'repair_percent' => 'Tỷ lệ quản lý (%)',
        'approved_option_id' => 'Phương án đã duyệt', 'approved_amount' => 'Mức chi đã duyệt', 'extra_amount' => 'Xin tăng lên', 'extra_reason' => 'Lý do chi thêm',
        'actual_cost' => 'Thực chi', 'fee' => 'Phí quản lý', 'repair_job_id' => 'Mã việc sửa', 'vendor' => 'Nhà thầu', 'spent_at' => 'Ngày chi', 'current_rent' => 'Tiền thuê hiện tại',
    ];

    public static function infolist(Schema $schema): Schema
    {
        $values = fn (string $name, string $label): KeyValueEntry => KeyValueEntry::make($name)->label($label)
            ->keyLabel('Trường')->valueLabel('Giá trị')
            ->state(fn (AuditLog $record): array => collect($record->{$name} ?? [])
                ->mapWithKeys(fn ($value, $key) => [self::FIELDS[$key] ?? $key => $value === null ? '—' : (is_bool($value) ? ($value ? 'Có' : 'Không') : (string) $value)])
                ->all())
            ->visible(fn (AuditLog $record): bool => filled($record->{$name}));

        return $schema->columns(2)->components([
            TextEntry::make('created_at')->label('Thời gian')->dateTime('d/m/Y H:i:s'),
            TextEntry::make('action')->label('Thao tác')->badge(),
            TextEntry::make('user_name')->label('Người thao tác')->placeholder('Chưa đăng nhập hoặc hệ thống'),
            TextEntry::make('subject_label')->label('Đối tượng')->placeholder('—'),
            TextEntry::make('ip')->label('Địa chỉ IP')->placeholder('—'),
            TextEntry::make('user_agent')->label('Thiết bị')->placeholder('—'),
            $values('before', 'Trước'),
            $values('after', 'Sau'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Thời gian')->dateTime('d/m/Y H:i:s'),
                TextColumn::make('user_name')->label('Người thao tác')->placeholder('—')->searchable(),
                TextColumn::make('action')->label('Thao tác')->badge(),
                TextColumn::make('subject_type')->label('Loại')->placeholder('—')
                    ->formatStateUsing(fn (string $state): string => self::SUBJECTS[$state] ?? $state),
                TextColumn::make('subject_label')->label('Đối tượng')->placeholder('—')->searchable(),
                TextColumn::make('ip')->label('IP')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('action')->label('Thao tác')->options(AuditAction::class),
                SelectFilter::make('subject_type')->label('Loại')->options(self::SUBJECTS),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('from')->label('Từ ngày')->native(false)->displayFormat('d/m/Y')->placeholder('ngày/tháng/năm'),
                        DatePicker::make('until')->label('Đến ngày')->native(false)->displayFormat('d/m/Y')->placeholder('ngày/tháng/năm'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
