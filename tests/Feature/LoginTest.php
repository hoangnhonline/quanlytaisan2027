<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function attempt(string $panel, string $email, string $password)
    {
        Filament::setCurrentPanel($panel);

        return Livewire::test(Login::class)
            ->fillForm(['email' => $email, 'password' => $password])
            ->call('authenticate');
    }

    public function test_staff_logs_in_and_it_is_recorded(): void
    {
        $user = User::factory()->role(Role::KeToan)->create();

        $this->attempt('quan-tri', $user->email, 'mat-khau-test-1')->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, AuditLog::where('action', AuditAction::Login)->where('user_id', $user->id)->count());
    }

    public function test_wrong_password_is_recorded_without_the_password(): void
    {
        $user = User::factory()->create();

        $this->attempt('quan-tri', $user->email, 'sai-mat-khau-9')->assertHasFormErrors(['email']);

        $this->assertGuest();
        $log = AuditLog::where('action', AuditAction::LoginFailed)->sole();
        $this->assertNull($log->user_id);
        $this->assertSame($user->email, $log->subject_label);
        $this->assertStringNotContainsString('sai-mat-khau-9', $log->toJson());
    }

    public function test_locked_account_and_wrong_portal_cannot_log_in(): void
    {
        $locked = User::factory()->role(Role::KeToan)->inactive()->create();
        $owner = User::factory()->role(Role::ChuNha)->create();
        $staff = User::factory()->role(Role::VanHanh)->create();

        $this->attempt('quan-tri', $locked->email, 'mat-khau-test-1')->assertHasFormErrors(['email']);
        $this->attempt('quan-tri', $owner->email, 'mat-khau-test-1')->assertHasFormErrors(['email']);
        $this->attempt('chu-nha', $staff->email, 'mat-khau-test-1')->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_repeated_attempts_are_blocked(): void
    {
        $user = User::factory()->role(Role::KeToan)->create();

        foreach (range(1, 5) as $i) {
            $this->attempt('quan-tri', $user->email, 'sai-mat-khau-9');
        }

        $this->attempt('quan-tri', $user->email, 'mat-khau-test-1');

        $this->assertGuest();
    }
}
