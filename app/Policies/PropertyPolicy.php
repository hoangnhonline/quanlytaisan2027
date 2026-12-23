<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Property;
use App\Models\User;

class PropertyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->role === Role::ChuNha || $user->role->can(Permission::ViewProperties));
    }

    public function view(User $user, Property $record): bool
    {
        // Chủ nhà chỉ xem được tài sản của mình.
        return $this->viewAny($user)
            && ($user->role !== Role::ChuNha || ($user->owner_id !== null && $record->owner_id === $user->owner_id));
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ManageProperties);
    }

    public function update(User $user, Property $record): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Property $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
