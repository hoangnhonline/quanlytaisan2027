<?php

namespace App\Filament\Resources\Owners\Pages;

use App\Enums\Permission;
use Illuminate\Support\Facades\Gate;

/** bank_account nằm trong $hidden của model, nên chỉ đưa vào form khi người dùng có quyền xem. */
trait FillsBankAccount
{
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (Gate::allows(Permission::ViewBankAccounts)) {
            $data['bank_account'] = $this->getRecord()->bank_account;
        }

        return $data;
    }
}
