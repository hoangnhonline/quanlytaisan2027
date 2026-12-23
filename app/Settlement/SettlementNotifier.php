<?php

namespace App\Settlement;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Báo trong hệ thống (biểu tượng chuông). Zalo và email thuộc giai đoạn sau. */
class SettlementNotifier
{
    public function owner(int $ownerId, string $title, string $body, string $url): void
    {
        $this->send(User::where('owner_id', $ownerId)->where('is_active', true)->get(), $title, $body, $url);
    }

    public function staff(Permission $permission, string $title, string $body, string $url): void
    {
        $roles = array_filter(Role::cases(), fn (Role $role) => $role->isStaff() && $role->can($permission));
        $this->send(User::whereIn('role', $roles)->where('is_active', true)->whereKeyNot(auth()->id())->get(), $title, $body, $url);
    }

    private function send(iterable $users, string $title, string $body, string $url): void
    {
        $message = Notification::make()->title($title)->body($body)
            ->actions([Action::make('open')->label('Xem')->url($url)->markAsRead()])->toDatabase();

        foreach ($users as $user) {
            $user->notifyNow($message);
        }
    }
}
