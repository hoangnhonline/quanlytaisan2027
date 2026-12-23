<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\LedgerTransaction;
use App\Models\User;

/** Màn hình chỉ để xem. Ghi và đảo giao dịch đi qua các nghiệp vụ thu, chi. */
class LedgerTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::RecordMoney);
    }

    public function view(User $user, LedgerTransaction $transaction): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, LedgerTransaction $transaction): bool
    {
        return false;
    }

    public function delete(User $user, LedgerTransaction $transaction): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
