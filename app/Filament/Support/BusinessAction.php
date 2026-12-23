<?php

namespace App\Filament\Support;

use App\Exceptions\BusinessException;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Chạy nghiệp vụ từ một nút bấm: vi phạm quy tắc thì hiện lý do và giữ nguyên form để sửa. */
class BusinessAction
{
    public static function run(Action $action, Closure $callback, string $success): void
    {
        try {
            $callback();
        } catch (BusinessException $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();
            $action->halt(true);
        }

        Notification::make()->success()->title($success)->send();
    }
}
