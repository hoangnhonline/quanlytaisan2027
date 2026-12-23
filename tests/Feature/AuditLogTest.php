<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_refuses_update_and_delete(): void
    {
        $log = AuditLog::record(AuditAction::Login);

        foreach ([fn () => $log->update(['ip' => '1.1.1.1']), fn () => $log->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('Nhật ký đã bị thay đổi.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_database_refuses_direct_update_and_delete(): void
    {
        AuditLog::record(AuditAction::Login);

        foreach ([fn () => DB::table('audit_logs')->update(['ip' => '1.1.1.1']), fn () => DB::table('audit_logs')->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('Nhật ký đã bị thay đổi.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }

        $this->assertSame(1, AuditLog::count());
    }

    public function test_bank_account_is_encrypted_and_hidden_from_the_log(): void
    {
        $owner = Owner::factory()->create(['bank_account' => 'STK-GIA-LAP']);

        $this->assertSame('STK-GIA-LAP', $owner->refresh()->bank_account);
        $this->assertStringNotContainsString('STK-GIA-LAP', DB::table('owners')->value('bank_account'));
        $this->assertSame('[đã ẩn]', AuditLog::sole()->after['bank_account']);
    }

    public function test_log_is_rolled_back_together_with_the_change(): void
    {
        try {
            DB::transaction(function (): void {
                Owner::factory()->create();
                throw new RuntimeException;
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Owner::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_director_reads_the_log(): void
    {
        $director = User::factory()->role(Role::GiamDoc)->create();
        $this->actingAs($director);
        $director->update(['phone' => '0911111111', 'is_active' => true]);

        $log = AuditLog::where('action', AuditAction::Updated)->sole();

        Livewire::test(ListAuditLogs::class)
            ->assertCanSeeTableRecords([$log])
            ->mountTableAction('view', $log)
            ->assertMountedActionModalSee('0911111111')
            ->assertMountedActionModalSee('Điện thoại');
    }
}
