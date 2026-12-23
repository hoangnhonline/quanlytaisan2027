<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MoneyOrder;
use App\Models\User;

class MoneyOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::RecordMoney);
    }

    public function view(User $user, MoneyOrder $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, MoneyOrder $record): bool
    {
        return false;
    }

    public function delete(User $user, MoneyOrder $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
