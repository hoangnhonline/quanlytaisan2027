<?php

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;

class RecordAuthEvents
{
    public function login(Login $event): void
    {
        AuditLog::record(AuditAction::Login, $event->user, user: $event->user);
    }

    public function logout(Logout $event): void
    {
        if ($event->user) {
            AuditLog::record(AuditAction::Logout, $event->user, user: $event->user);
        }
    }

    /** Người thao tác để trống vì chưa xác thực được; chỉ ghi email đã nhập, không ghi mật khẩu. */
    public function failed(Failed $event): void
    {
        AuditLog::record(
            AuditAction::LoginFailed,
            $event->user,
            label: mb_substr((string) ($event->credentials['email'] ?? ''), 0, 255),
        );
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'login',
            Logout::class => 'logout',
            Failed::class => 'failed',
        ];
    }
}
