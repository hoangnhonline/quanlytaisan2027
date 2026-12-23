<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AuditAction: string implements HasColor, HasLabel
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Login = 'login';
    case Logout = 'logout';
    case LoginFailed = 'login_failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Created => 'Tạo mới',
            self::Updated => 'Sửa',
            self::Deleted => 'Xóa',
            self::Login => 'Đăng nhập',
            self::Logout => 'Đăng xuất',
            self::LoginFailed => 'Đăng nhập sai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Created => 'success',
            self::Updated => 'warning',
            self::Deleted, self::LoginFailed => 'danger',
            self::Login, self::Logout => 'gray',
        };
    }
}
