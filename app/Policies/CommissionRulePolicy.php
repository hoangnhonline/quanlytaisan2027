<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\CommissionRule;
use App\Models\User;

class CommissionRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ViewRates);
    }

    public function view(User $user, CommissionRule $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ManageRates);
    }

    public function update(User $user, CommissionRule $record): bool
    {
        return false;
    }

    public function delete(User $user, CommissionRule $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
