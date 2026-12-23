<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ViewLeases);
    }

    public function view(User $user, Tenant $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ManageLeases);
    }

    public function update(User $user, Tenant $record): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Tenant $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
