<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StatementStatus;
use App\Models\OwnerStatement;
use App\Models\User;

class OwnerStatementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->role === Role::ChuNha || $user->role->can(Permission::RecordMoney));
    }

    public function view(User $user, OwnerStatement $record): bool
    {
        return $this->viewAny($user) && ($user->role !== Role::ChuNha
            // Chủ nhà chỉ thấy sao kê của mình, sau khi giám đốc đã duyệt.
            || ($user->owner_id !== null && $record->owner_id === $user->owner_id && $record->status === StatementStatus::DaChot));
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, OwnerStatement $record): bool
    {
        return false;
    }

    public function delete(User $user, OwnerStatement $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
