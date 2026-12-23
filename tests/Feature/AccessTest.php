<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/quan-tri')->assertRedirect('/quan-tri/login');
        $this->get('/chu-nha')->assertRedirect('/chu-nha/login');
        $this->get('/')->assertRedirect('/chu-nha');
    }

    /** @return array<string, array{Role, int, int, int}> */
    public static function roles(): array
    {
        // vai trò, trang quản trị, cổng chủ nhà, trang tài khoản và nhật ký
        return [
            'giám đốc' => [Role::GiamDoc, 200, 403, 200],
            'vận hành' => [Role::VanHanh, 200, 403, 403],
            'kế toán' => [Role::KeToan, 200, 403, 403],
            'chủ nhà' => [Role::ChuNha, 403, 200, 403],
        ];
    }

    #[DataProvider('roles')]
    public function test_each_role_only_opens_its_own_pages(Role $role, int $admin, int $portal, int $director): void
    {
        $this->actingAs(User::factory()->role($role)->create());

        $this->get('/quan-tri')->assertStatus($admin);
        $this->get('/chu-nha')->assertStatus($portal);
        $this->get('/quan-tri/tai-khoan')->assertStatus($director);
        $this->get('/quan-tri/tai-khoan/create')->assertStatus($director);
        $this->get('/quan-tri/nhat-ky')->assertStatus($director);
    }

    public function test_locking_an_account_takes_effect_while_logged_in(): void
    {
        $user = User::factory()->role(Role::KeToan)->create();
        $this->actingAs($user)->get('/quan-tri')->assertOk();

        $user->update(['is_active' => false]);

        $this->get('/quan-tri')->assertForbidden();
        $this->assertFalse(Gate::forUser($user)->allows(Permission::RecordMoney));
    }

    public function test_permissions_match_the_approved_design(): void
    {
        $expected = [
            'rates.manage' => [Role::GiamDoc],
            'rates.view' => [Role::GiamDoc, Role::VanHanh, Role::KeToan],
            'repairs.propose' => [Role::GiamDoc, Role::VanHanh],
            'repairs.view' => [Role::GiamDoc, Role::VanHanh, Role::KeToan],
            'repairs.approve' => [Role::ChuNha],
            'money.record' => [Role::GiamDoc, Role::KeToan],
            'payouts.prepare' => [Role::KeToan],
            'payouts.approve' => [Role::GiamDoc],
            'properties.view' => [Role::GiamDoc, Role::VanHanh, Role::KeToan],
            'properties.manage' => [Role::GiamDoc, Role::VanHanh],
            'bank-accounts.view' => [Role::GiamDoc, Role::KeToan],
            'bank-accounts.manage' => [Role::GiamDoc],
            'documents.delete' => [Role::GiamDoc],
            'leases.view' => [Role::GiamDoc, Role::VanHanh, Role::KeToan],
            'leases.manage' => [Role::GiamDoc, Role::VanHanh],
            'tenant-documents.view' => [Role::GiamDoc, Role::KeToan],
            'users.manage' => [Role::GiamDoc],
            'audit-logs.view' => [Role::GiamDoc],
        ];

        $this->assertCount(count(Permission::cases()), $expected);

        foreach (Role::cases() as $role) {
            $user = User::factory()->role($role)->create();

            foreach ($expected as $permission => $roles) {
                $this->assertSame(
                    in_array($role, $roles, true),
                    Gate::forUser($user)->allows($permission),
                    "{$role->value} / {$permission}",
                );
            }
        }
    }
}
