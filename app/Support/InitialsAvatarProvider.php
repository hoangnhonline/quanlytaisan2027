<?php

namespace App\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/** Vẽ ảnh đại diện tại chỗ. Mặc định của Filament gửi tên người dùng sang ui-avatars.com. */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $words = preg_split('/\s+/u', trim(Filament::getNameForDefaultAvatar($record)));
        $initial = e(mb_strtoupper(mb_substr((string) end($words), 0, 1)));

        return 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#4a1743"/>'
            .'<text x="32" y="42" font-family="sans-serif" font-size="28" fill="#fff" text-anchor="middle">'.$initial.'</text></svg>'
        );
    }
}
