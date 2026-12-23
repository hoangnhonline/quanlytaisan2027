<?php

namespace App\Repairs;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\RepairJob;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Báo trong hệ thống (biểu tượng chuông). Zalo và email thuộc giai đoạn sau. */
class RepairNotifier
{
    public function owner(RepairJob $job, string $title): void
    {
        $users = User::where('owner_id', $job->property->owner_id)->where('is_active', true)->get();
        $this->send($users, $title, $job, url("/chu-nha/sua-chua/{$job->id}"));
    }

    public function staff(RepairJob $job, string $title, Permission $permission = Permission::ProposeRepairs): void
    {
        $roles = array_filter(Role::cases(), fn (Role $role) => $role->isStaff() && $role->can($permission));
        $users = User::whereIn('role', $roles)->where('is_active', true)->whereKeyNot(auth()->id())->get();
        $this->send($users, $title, $job, url("/quan-tri/sua-chua/{$job->id}"));
    }

    private function send(iterable $users, string $title, RepairJob $job, string $url): void
    {
        $message = Notification::make()->title($title)->body("{$job->title}, {$job->property->name}")
            ->actions([Action::make('open')->label('Xem')->url($url)->markAsRead()])
            ->toDatabase();

        foreach ($users as $user) {
            // Ghi ngay, không qua hàng đợi, để máy chưa chạy queue worker vẫn có thông báo.
            $user->notifyNow($message);
        }
    }
}
