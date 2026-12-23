<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\AuditLog;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->director = User::factory()->role(Role::GiamDoc)->create();
        $this->actingAs($this->director);
    }

    public function test_director_creates_an_owner_account(): void
    {
        $owner = Owner::factory()->create();

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Chị Hà', 'email' => 'ha@example.com', 'password' => 'abcdefgh12', 'role' => Role::ChuNha])
            ->call('create')
            ->assertHasFormErrors(['owner_id' => 'required'])
            ->fillForm(['owner_id' => $owner->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'ha@example.com')->sole();
        $this->assertSame($owner->id, $user->owner_id);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('abcdefgh12', $user->password));

        $log = AuditLog::where('action', AuditAction::Created)->where('subject_type', 'user')->where('subject_id', $user->id)->sole();
        $this->assertSame($this->director->id, $log->user_id);
        $this->assertSame('[đã ẩn]', $log->after['password']);
    }

    public function test_weak_password_and_duplicate_email_are_rejected(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'A', 'email' => $this->director->email, 'password' => 'ngan1', 'role' => Role::KeToan])
            ->call('create')
            ->assertHasFormErrors(['email', 'password']);
    }

    public function test_editing_without_password_keeps_the_old_one(): void
    {
        $user = User::factory()->role(Role::VanHanh)->create();
        $hash = $user->password;

        Livewire::test(EditUser::class, ['record' => $user->id])
            ->fillForm(['role' => Role::KeToan])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertSame($hash, $user->password);

        $log = AuditLog::where('action', AuditAction::Updated)->sole();
        $this->assertSame(['role' => 'van_hanh'], $log->before);
        $this->assertSame(['role' => 'ke_toan'], $log->after);
    }

    public function test_changing_role_away_from_owner_clears_the_owner_link(): void
    {
        $user = User::factory()->role(Role::ChuNha)->create();
        $user->update(['role' => Role::VanHanh]);

        $this->assertNull($user->refresh()->owner_id);
    }

    public function test_director_cannot_demote_or_lock_self(): void
    {
        User::factory()->role(Role::GiamDoc)->create();

        Livewire::test(EditUser::class, ['record' => $this->director->id])
            ->fillForm(['role' => Role::KeToan, 'is_active' => false])
            ->call('save');

        $this->director->refresh();
        $this->assertSame(Role::GiamDoc, $this->director->role);
        $this->assertTrue($this->director->is_active);
    }

    public function test_last_active_director_is_protected(): void
    {
        User::factory()->role(Role::GiamDoc)->inactive()->create();

        $this->expectException(ValidationException::class);
        $this->director->update(['is_active' => false]);
    }

    public function test_first_director_is_created_from_the_command_line(): void
    {
        $this->artisan('app:tao-giam-doc')
            ->expectsQuestion('Họ tên', 'Hoàng')
            ->expectsQuestion('Email đăng nhập', 'giamdoc@example.com')
            ->expectsQuestion('Mật khẩu (ít nhất 10 ký tự, có chữ và số)', 'abcdefgh12')
            ->expectsQuestion('Nhập lại mật khẩu', 'abcdefgh12')
            ->assertSuccessful();

        $this->assertSame(Role::GiamDoc, User::where('email', 'giamdoc@example.com')->sole()->role);
    }
}
