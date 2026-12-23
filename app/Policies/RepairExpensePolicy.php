<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\RepairExpense;
use App\Models\User;

class RepairExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ViewRepairs);
    }

    public function view(User $user, RepairExpense $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, RepairExpense $record): bool
    {
        return false;
    }

    public function delete(User $user, RepairExpense $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
