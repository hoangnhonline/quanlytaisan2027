<?php

namespace App\Filament\Resources\Owners;

use App\Enums\LedgerAccount;
use App\Enums\Permission;
use App\Filament\RelationManagers\CommissionRulesRelationManager;
use App\Filament\RelationManagers\DocumentsRelationManager;
use App\Filament\Support\Money;
use App\Ledger\Ledger;
use App\Models\Owner;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class OwnerResource extends Resource
{
    protected static ?string $model = Owner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'chủ nhà';

    protected static ?string $pluralModelLabel = 'chủ nhà';

    protected static ?string $navigationLabel = 'Chủ nhà';

    protected static ?int $navigationSort = 1;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'chu-nha';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Thông tin chủ nhà')->columns(2)->schema([
                TextInput::make('name')->label('Họ tên')->required()->maxLength(255),
                TextInput::make('residence')->label('Đang ở')->maxLength(255),
                TextInput::make('phone')->label('Điện thoại')->tel()->maxLength(30),
                TextInput::make('email')->label('Email')->email()->maxLength(255),
                Textarea::make('bank_account')->label('Tài khoản nhận tiền')->rows(2)->maxLength(500)->columnSpanFull()
                    ->placeholder('Ngân hàng, số tài khoản, tên chủ tài khoản')
                    ->helperText('Được mã hóa khi lưu. Chỉ giám đốc sửa được, kế toán xem được.')
                    ->visible(fn (): bool => Gate::allows(Permission::ViewBankAccounts))
                    ->disabled(fn (): bool => Gate::denies(Permission::ManageBankAccounts)),
                Money::input('reserve_limit')->label('Hạn mức mỗi lần chi khẩn cấp')->required()->default(0)
                    ->helperText('Mức chủ nhà đã đồng ý, gồm cả phí quản lý. Để 0 nếu không cho chi khi chưa duyệt. Chỉ giám đốc sửa được.')
                    ->disabled(fn (): bool => Gate::denies(Permission::ManageRates)),
                TextEntry::make('reserve_balance')->label('Quỹ dự phòng đang giữ')->visibleOn(['view', 'edit'])
                    ->state(fn (Owner $record): string => Money::format(app(Ledger::class)->balance(LedgerAccount::OwnerReserve, $record))),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Họ tên')->searchable()->sortable(),
                TextColumn::make('residence')->label('Đang ở')->placeholder('—')->searchable(),
                TextColumn::make('phone')->label('Điện thoại')->placeholder('—')->searchable(),
                TextColumn::make('properties_count')->label('Số tài sản')->counts('properties')->sortable(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [CommissionRulesRelationManager::class, DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOwners::route('/'),
            'create' => Pages\CreateOwner::route('/create'),
            'view' => Pages\ViewOwner::route('/{record}'),
            'edit' => Pages\EditOwner::route('/{record}/edit'),
        ];
    }
}
