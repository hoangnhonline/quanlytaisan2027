<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ViewProperties);
    }

    public function view(User $user, Document $record): bool
    {
        // Chủ nhà chỉ mở được ảnh và chứng từ sửa chữa của nhà mình.
        if ($user->role === Role::ChuNha) {
            $job = match ($record->documentable_type) {
                'repair_job' => $record->documentable,
                'repair_expense' => $record->documentable?->job,
                default => null,
            };

            return $job !== null && $user->can('view', $job);
        }

        // Giấy tờ tùy thân của khách thuê chỉ giám đốc và kế toán mở được.
        if ($record->documentable_type === 'tenant' && ! $user->role->can(Permission::ViewTenantDocuments)) {
            return false;
        }

        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->role->can(Permission::ManageProperties);
    }

    public function update(User $user, Document $record): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Document $record): bool
    {
        return $user->is_active && $user->role->can(Permission::DeleteDocuments);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
