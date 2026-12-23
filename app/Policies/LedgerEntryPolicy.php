<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\LedgerEntry;
use App\Models\User;

/** Danh sách thu chi của cổng chủ nhà. Nhân viên xem qua Sổ cái. */
class LedgerEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === Role::ChuNha;
    }

    public function view(User $user, LedgerEntry $record): bool
    {
        return $this->viewAny($user) && $user->owner_id !== null && $record->owner_id === $user->owner_id
            && in_array($record->account, LedgerEntry::OWNER_ACCOUNTS, true);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, LedgerEntry $record): bool
    {
        return false;
    }

    public function delete(User $user, LedgerEntry $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
