<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Unit;
use App\Models\User;

class UnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ViewProperties);
    }

    public function view(User $user, Unit $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ManageProperties);
    }

    public function update(User $user, Unit $record): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Unit $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
