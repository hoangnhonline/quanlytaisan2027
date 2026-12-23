<?php

namespace App\Filament\Resources\Users;

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = 'tài khoản';

    protected static ?string $pluralModelLabel = 'tài khoản';

    protected static ?string $navigationLabel = 'Tài khoản';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'tai-khoan';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $isSelf = fn (?User $record): bool => $record !== null && $record->is(auth()->user());

        return $schema->columns(1)->components([
            Section::make('Người dùng')->columns(2)->schema([
                TextInput::make('name')->label('Họ tên')->required()->maxLength(255),
                TextInput::make('email')->label('Email đăng nhập')->email()->required()->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('phone')->label('Điện thoại')->tel()->maxLength(30),
                TextInput::make('password')->label('Mật khẩu')->password()->revealable()
                    ->rule(Password::defaults())
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText(fn (string $operation): string => $operation === 'create'
                        ? 'Ít nhất 10 ký tự, có chữ và số.'
                        : 'Bỏ trống nếu không đổi. Ít nhất 10 ký tự, có chữ và số.'),
            ]),
            Section::make('Quyền')->columns(2)->schema([
                Select::make('role')->label('Vai trò')->options(Role::class)->required()->live()
                    ->disabled($isSelf)
                    ->helperText(fn (?User $record): ?string => $isSelf($record) ? 'Không tự đổi vai trò của chính mình.' : null),
                Select::make('owner_id')->label('Chủ nhà')->relationship('owner', 'name')
                    ->searchable()->preload()
                    ->visible(fn (Get $get): bool => $get('role') === Role::ChuNha)
                    ->required()
                    ->createOptionForm([
                        TextInput::make('name')->label('Tên chủ nhà')->required()->maxLength(255),
                        TextInput::make('residence')->label('Đang ở')->maxLength(255),
                        TextInput::make('phone')->label('Điện thoại')->tel()->maxLength(30),
                    ]),
                Toggle::make('is_active')->label('Đang hoạt động')->default(true)->disabled($isSelf)
                    ->helperText('Tắt để khóa tài khoản. Tài khoản không bị xóa để giữ nhật ký.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('owner'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Họ tên')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Vai trò')->badge(),
                TextColumn::make('owner.name')->label('Chủ nhà')->placeholder('—'),
                IconColumn::make('is_active')->label('Hoạt động')->boolean(),
            ])
            ->filters([
                SelectFilter::make('role')->label('Vai trò')->options(Role::class),
                TernaryFilter::make('is_active')->label('Đang hoạt động'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
