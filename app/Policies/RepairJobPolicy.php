<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\RepairJob;
use App\Models\User;

class RepairJobPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->role === Role::ChuNha || $user->role->can(Permission::ViewRepairs));
    }

    public function view(User $user, RepairJob $job): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $user->role === Role::ChuNha
            ? $user->owner_id !== null && $job->property->owner_id === $user->owner_id
            : $user->role->can(Permission::ViewRepairs);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ProposeRepairs);
    }

    public function update(User $user, RepairJob $job): bool
    {
        return $this->create($user) && $job->isEditable();
    }

    /** Chủ nhà quyết định: phải đúng nhà của mình. Nhân viên, kể cả giám đốc, không duyệt thay. */
    public function decide(User $user, RepairJob $job): bool
    {
        return $user->role->can(Permission::ApproveRepairs) && $this->view($user, $job);
    }

    public function delete(User $user, RepairJob $job): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
