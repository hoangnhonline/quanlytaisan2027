<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Listeners\RecordAuthEvents;
use App\Models\CommissionRule;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\LedgerTransaction;
use App\Models\MoneyOrder;
use App\Models\Owner;
use App\Models\OwnerStatement;
use App\Models\Payment;
use App\Models\Property;
use App\Models\RepairExpense;
use App\Models\RepairJob;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Relation::morphMap([
            'user' => User::class,
            'owner' => Owner::class,
            'property' => Property::class,
            'unit' => Unit::class,
            'commission_rule' => CommissionRule::class,
            'document' => Document::class,
            'tenant' => Tenant::class,
            'lease' => Lease::class,
            'invoice' => Invoice::class,
            'payment' => Payment::class,
            'repair_job' => RepairJob::class,
            'repair_expense' => RepairExpense::class,
            'owner_statement' => OwnerStatement::class,
            'money_order' => MoneyOrder::class,
            'ledger_transaction' => LedgerTransaction::class,
        ]);

        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->is_active && $user->role->can($permission));
        }

        Event::subscribe(RecordAuthEvents::class);
    }
}
