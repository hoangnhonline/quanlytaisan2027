<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Lease;
use App\Models\User;

class LeasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->role === Role::ChuNha || $user->role->can(Permission::ViewLeases));
    }

    public function view(User $user, Lease $record): bool
    {
        // Chủ nhà chỉ xem được tài sản của mình.
        return $this->viewAny($user)
            && ($user->role !== Role::ChuNha || ($user->owner_id !== null && $record->unit->property->owner_id === $user->owner_id));
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ManageLeases);
    }

    public function update(User $user, Lease $record): bool
    {
        return false;
    }

    public function delete(User $user, Lease $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
