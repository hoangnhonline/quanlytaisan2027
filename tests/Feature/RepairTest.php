<?php

namespace Tests\Feature;

use App\Billing\InvoiceService;
use App\Billing\LeaseService;
use App\Enums\CommissionKind;
use App\Enums\LedgerAccount as Account;
use App\Enums\RepairDecision;
use App\Enums\RepairStatus as Status;
use App\Enums\Role;
use App\Exceptions\BusinessException;
use App\Filament\ChuNha\Resources\Repairs\Pages\ListRepairs as OwnerList;
use App\Filament\ChuNha\Resources\Repairs\Pages\ViewRepair as OwnerView;
use App\Filament\Resources\Owners\Pages\EditOwner;
use App\Filament\Resources\Owners\Pages\ViewOwner;
use App\Filament\Resources\Repairs\Pages\CreateRepair;
use App\Filament\Resources\Repairs\Pages\EditRepair;
use App\Filament\Resources\Repairs\Pages\ListRepairs;
use App\Filament\Resources\Repairs\Pages\ViewRepair;
use App\Filament\Resources\Repairs\RelationManagers\ExpensesRelationManager;
use App\Ledger\Ledger;
use App\Ledger\MoneyFlows;
use App\Models\CommissionRule;
use App\Models\Document;
use App\Models\LedgerTransaction;
use App\Models\Property;
use App\Models\RepairApproval;
use App\Models\RepairExpense;
use App\Models\RepairJob;
use App\Models\Tenant;
use App\Models\User;
use App\Repairs\RepairService;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RepairTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $ownerUser;

    private Property $property;

    private RepairService $repairs;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Document::DISK);
        $this->director = User::factory()->role(Role::GiamDoc)->create();
        $this->as($this->director);
        $this->property = Property::factory()->create();
        $this->property->createUnits();
        $this->ownerUser = User::factory()->create(['role' => Role::ChuNha, 'owner_id' => $this->property->owner_id]);
        $this->repairs = app(RepairService::class);
        foreach (['cho_thue' => 12, 'sua_chua' => 5] as $kind => $percent) {
            CommissionRule::create(['owner_id' => $this->property->owner_id, 'kind' => $kind, 'percent' => $percent, 'effective_from' => today(), 'created_by' => $this->director->id]);
        }
    }

    private function as(User $user, ?string $panel = null): void
    {
        $this->flushSession();
        $this->actingAs($user);
        Filament::setCurrentPanel($panel ?? ($user->role === Role::ChuNha ? 'chu-nha' : 'quan-tri'));
    }

    private function twoOptions(): array
    {
        return [
            ['name' => 'Sửa cơ bản', 'days' => 20, 'expected_rent' => 20_000_000, 'items' => [['name' => 'Chống thấm', 'amount' => 38_000_000], ['name' => 'Điện nước', 'amount' => 26_000_000], ['name' => 'Sơn', 'amount' => 18_000_000]]],
            ['name' => 'Thêm nội thất', 'days' => 32, 'expected_rent' => 32_000_000, 'items' => [['name' => 'Trọn gói', 'amount' => 146_000_000]]],
        ];
    }

    private function draft(): RepairJob
    {
        return $this->repairs->create(['property_id' => $this->property->id, 'title' => 'Cải tạo', 'reason' => 'Mái thấm'], $this->twoOptions());
    }

    private function approved(): RepairJob
    {
        $job = $this->repairs->submit($this->draft());
        $this->as($this->ownerUser);
        $job = $this->repairs->approve($job, $job->currentOptions()->first()->id);
        $this->as($this->director);

        return $job;
    }

    private function advance(RepairJob $job, int $amount, string $key = 'a'): RepairJob
    {
        return $this->repairs->receiveAdvance($job, $amount, CarbonImmutable::now(), "FT-{$key}", $key);
    }

    private function working(): RepairJob
    {
        return $this->repairs->start($this->advance($this->approved(), 86_100_000));
    }

    private function spend(RepairJob $job, int $amount, string $key): RepairExpense
    {
        return $this->repairs->addExpense($job, 'Thợ Ba', $amount, CarbonImmutable::now(), "CK-{$key}", ['path' => "documents/{$key}.png"], $key);
    }

    private function balance(Account $account): int
    {
        return app(Ledger::class)->balance($account);
    }

    private function assertRefused(callable $action, string $message, string $class = BusinessException::class): void
    {
        $before = [LedgerTransaction::count(), RepairApproval::count(), RepairExpense::count(), RepairJob::pluck('status')->all()];

        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e, $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertEquals($before, [LedgerTransaction::count(), RepairApproval::count(), RepairExpense::count(), RepairJob::pluck('status')->all()]);

            return;
        }

        $this->fail("Đáng lẽ phải từ chối: {$message}");
    }

    public function test_whole_job_matches_the_design_numbers(): void
    {
        $job = $this->approved();
        $this->assertSame([Status::ChoUng, 82_000_000, 86_100_000], [$job->status, $job->approved_amount, $this->repairs->missingAdvance($job)]);

        $job = $this->advance($job, 86_100_000);
        $this->assertSame(Status::SanSang, $job->status);
        $job = $this->repairs->start($job);
        $this->spend($job, 50_000_000, 'e1');
        $this->spend($job, 30_000_000, 'e2');
        $job = $this->repairs->complete($job);

        $this->assertSame([Status::HoanThanh, 80_000_000, 4_000_000, 2_100_000], [$job->status, $job->actual_cost, $job->fee, $this->repairs->held($job)]);
        $job = $this->repairs->refundSurplus($job, CarbonImmutable::now(), 'FT-R', 'r');
        $this->assertSame([4_000_000, 4_000_000, 0], [$this->balance(Account::Bank), $this->balance(Account::FeeIncome), $this->repairs->held($job)]);
        $this->assertRefused(fn () => $this->repairs->refundSurplus($job, CarbonImmutable::now(), 'FT-R2', 'r2'), 'Không còn tiền dư');
    }

    public function test_work_cannot_start_before_approval_and_full_advance(): void
    {
        $job = $this->repairs->submit($this->draft());
        $this->assertRefused(fn () => $this->repairs->start($job), 'Chờ chủ nhà duyệt');
        $this->assertRefused(fn () => $this->advance($job, 1), 'Chờ chủ nhà duyệt');

        $job = $this->approved();
        $job = $this->advance($job, 86_099_999);
        $this->assertSame(Status::ChoUng, $job->status);
        $this->assertRefused(fn () => $this->repairs->start($job), 'Chờ chủ nhà ứng tiền');
        $this->assertRefused(fn () => $this->spend($job, 1, 'x'), 'Chờ chủ nhà ứng tiền');
        $this->assertRefused(fn () => $this->advance($job, 2, 'b'), 'không quá 1 đ');
        $this->assertSame(Status::SanSang, $this->advance($job, 1, 'c')->status);
    }

    public function test_only_the_right_owner_can_decide(): void
    {
        $job = $this->repairs->submit($this->draft());
        $option = $job->currentOptions()->first()->id;
        $strangers = [$this->director, User::factory()->role(Role::VanHanh)->create(), User::factory()->role(Role::KeToan)->create(), User::factory()->role(Role::ChuNha)->create()];

        foreach ($strangers as $user) {
            $this->as($user);
            $this->assertRefused(fn () => $this->repairs->approve($job, $option), '', AuthorizationException::class);
            $this->assertRefused(fn () => $this->repairs->requestChange($job, 'x'), '', AuthorizationException::class);
        }

        $this->as($this->ownerUser);
        $this->assertSame(Status::ChoUng, $this->repairs->approve($job, $option)->status);
        $approval = RepairApproval::sole();
        $this->assertSame([$this->ownerUser->id, RepairDecision::Duyet, 86_100_000, $option], [$approval->user_id, $approval->decision, $approval->amount, $approval->option_id]);
    }

    public function test_revision_keeps_the_old_version_and_old_options_cannot_be_approved(): void
    {
        $job = $this->repairs->submit($this->draft());
        $old = $job->currentOptions()->first()->id;
        $this->as($this->ownerUser);
        $job = $this->repairs->requestChange($job, 'Lấy thêm báo giá');
        $this->as($this->director);
        $this->assertRefused(fn () => $this->repairs->submit($job), 'Chủ nhà yêu cầu chỉnh');

        $options = $this->twoOptions();
        $options[0]['items'][2]['amount'] = 10_000_000;
        $job = $this->repairs->submit($this->repairs->update($job, ['title' => 'Cải tạo', 'reason' => 'Mái thấm', 'property_id' => $this->property->id, 'unit_id' => null], $options));

        $this->assertSame(2, $job->version);
        $this->assertSame(4, $job->options()->count());
        $this->as($this->ownerUser);
        $this->assertRefused(fn () => $this->repairs->approve($job, $old), 'Phương án đã thay đổi');
        $this->assertSame(74_000_000, $this->repairs->approve($job, $job->currentOptions()->first()->id)->approved_amount);
    }

    public function test_overspending_stops_until_the_owner_approves_and_pays_more(): void
    {
        $job = $this->working();
        $this->spend($job, 80_000_000, 'e1');
        $this->assertRefused(fn () => $this->spend($job, 2_000_001, 'e2'), 'Còn được chi 2.000.000 đ');
        $this->assertRefused(fn () => $this->repairs->requestExtra($job, 82_000_000, 'x'), 'phải lớn hơn');
        $job = $this->repairs->requestExtra($job, 90_000_000, 'Phát hiện dột thêm');
        $this->assertRefused(fn () => $this->spend($job, 1, 'e3'), 'Chờ duyệt chi thêm');
        $this->assertRefused(fn () => $this->repairs->complete($job), 'Chờ duyệt chi thêm');

        $this->as($this->ownerUser);
        $job = $this->repairs->decideExtra($job, true);
        $this->as($this->director);
        $this->assertSame([Status::ChoUng, 8_400_000], [$job->status, $this->repairs->missingAdvance($job)]);
        $job = $this->advance($job, 8_400_000, 'b');
        $this->assertSame(Status::ThiCong, $job->status);
        $this->spend($job, 10_000_000, 'e4');
        $job = $this->repairs->complete($job);
        $this->assertSame([90_000_000, 4_500_000, 0], [$job->actual_cost, $job->fee, $this->repairs->held($job)]);
    }

    public function test_rejected_extra_keeps_the_old_ceiling(): void
    {
        $job = $this->repairs->requestExtra($this->working(), 90_000_000, 'x');
        $this->as($this->ownerUser);
        $job = $this->repairs->decideExtra($job, false);
        $this->assertSame([Status::ThiCong, 82_000_000, null], [$job->status, $job->approved_amount, $job->extra_amount]);
    }

    public function test_owner_funds_from_rent_and_reserve_with_consent_each_time(): void
    {
        $flows = app(MoneyFlows::class);
        $flows->receiveRent($this->property, 50_000_000, 0, '12.00', 'rent');
        $flows->receiveReserve($this->property->owner, 60_000_000, 'reserve');
        $job = $this->approved();
        $this->assertRefused(fn () => $this->repairs->fundFrom($job, Account::OwnerRent, 1, 'k'), '', AuthorizationException::class);

        $this->as($this->ownerUser);
        $job = $this->repairs->fundFrom($job, Account::OwnerRent, 44_000_000, 'k1');
        $job = $this->repairs->fundFrom($job, Account::OwnerRent, 44_000_000, 'k1');
        $this->assertSame([42_100_000, 0], [$this->repairs->missingAdvance($job), $this->balance(Account::OwnerRent)]);
        $this->assertRefused(fn () => $this->repairs->fundFrom($job, Account::OwnerRent, 1, 'k2'), 'Tiền thuê của chủ nhà');
        $job = $this->repairs->fundFrom($job, Account::OwnerReserve, 42_100_000, 'k3');
        $this->assertSame(Status::SanSang, $job->status);
        $this->assertSame([RepairDecision::Duyet, RepairDecision::DungTienThue, RepairDecision::DungQuy], $job->approvals()->orderBy('id')->get()->pluck('decision')->all());
        $this->assertSame(110_000_000, $this->balance(Account::Bank));
    }

    public function test_surplus_can_be_kept_and_cancelled_job_returns_the_advance(): void
    {
        $job = $this->working();
        $this->spend($job, 80_000_000, 'e1');
        $job = $this->repairs->complete($job);
        $this->as($this->ownerUser);
        $this->repairs->keepSurplus($job);
        $this->assertSame([2_100_000, 0], [$this->balance(Account::OwnerReserve), $this->repairs->held($job)]);
        $this->assertRefused(fn () => $this->repairs->keepSurplus($job), 'Không còn tiền dư');

        $this->as($this->director);
        $other = $this->advance($this->approved(), 1_000_000, 'z');
        $other = $this->repairs->cancel($other);
        $this->repairs->refundSurplus($other, CarbonImmutable::now(), 'FT-Z', 'z2');
        $this->assertSame(0, $this->balance(Account::OwnerAdvance));
    }

    public function test_started_job_cannot_be_cancelled_and_needs_expenses_to_complete(): void
    {
        $job = $this->working();
        $this->assertRefused(fn () => $this->repairs->cancel($job), 'Đang thi công');
        $this->assertRefused(fn () => $this->repairs->complete($job), 'Chưa ghi khoản chi');
    }

    public function test_double_click_and_reversed_expense(): void
    {
        $job = $this->working();
        $expense = $this->spend($job, 10_000_000, 'e1');
        $this->assertTrue($expense->is($this->spend($job, 10_000_000, 'e1')));
        $this->assertSame(1, Document::where('documentable_type', 'repair_expense')->count());

        $this->repairs->reverseExpense($expense, 'Nhầm thợ');
        $this->repairs->reverseExpense($expense, 'Bấm lại');
        $this->assertSame([86_100_000, 82_000_000], [$this->repairs->held($job), $this->repairs->remainingBudget($job)]);
    }

    public function test_emergency_is_limited_by_cap_and_reserve(): void
    {
        $data = ['property_id' => $this->property->id, 'title' => 'Vỡ ống nước', 'reason' => 'Ngập phòng'];
        $owner = $this->property->owner;
        $this->assertRefused(fn () => $this->repairs->createEmergency($data), 'chưa có hạn mức');
        $owner->update(['reserve_limit' => 2_100_000]);
        $this->assertRefused(fn () => $this->repairs->createEmergency($data), 'đang trống');
        app(MoneyFlows::class)->receiveReserve($owner, 5_000_000, 'q');

        $job = $this->repairs->createEmergency($data);
        $this->assertSame([Status::ThiCong, 2_000_000], [$job->status, $this->repairs->remainingBudget($job)]);
        $this->assertGreaterThan(0, $this->ownerUser->notifications()->count());
        $this->assertRefused(fn () => $this->spend($job, 2_000_001, 'e0'), 'Còn được chi 2.000.000 đ');
        $this->spend($job, 1_500_000, 'e1');
        $this->assertRefused(fn () => $this->spend($job, 500_001, 'e2'), 'Còn được chi 500.000 đ');
        $this->assertRefused(fn () => $this->repairs->requestExtra($job, 9_000_000, 'x'), 'hạn mức quỹ dự phòng');
        $job = $this->repairs->complete($job);
        $this->assertSame([75_000, 3_425_000], [$job->fee, $this->balance(Account::OwnerReserve)]);

        app(MoneyFlows::class)->refundReserve($owner, 2_375_000, 'q2');
        $this->assertSame(1_000_000, $this->repairs->remainingBudget($this->repairs->createEmergency($data)));
    }

    public function test_payback_uses_only_the_extra_rent_after_commission(): void
    {
        $job = $this->repairs->submit($this->draft());
        $this->assertSame(4.9, $this->repairs->paybackMonths($job, $job->currentOptions()->with('items')->first()));

        app(LeaseService::class)->create(['unit_id' => $this->property->units()->sole()->id, 'tenant_id' => Tenant::create(['name' => 'K'])->id,
            'start_date' => today(), 'end_date' => today()->addYear(), 'rent' => 20_000_000, 'deposit' => 0, 'due_day' => 5]);
        $job = $this->repairs->submit($this->draft());
        $this->assertSame(20_000_000, $job->current_rent);
        [$a, $b] = $job->currentOptions()->with('items')->get()->all();
        $this->assertNull($this->repairs->paybackMonths($job, $a));
        $this->assertSame(14.5, $this->repairs->paybackMonths($job, $b)); // 153,3 triệu ÷ (12 triệu × 88%)
    }

    public function test_missing_repair_rate_blocks_sending(): void
    {
        $other = Property::factory()->create();
        $job = $this->repairs->create(['property_id' => $other->id, 'title' => 'x', 'reason' => 'x'], $this->twoOptions());
        $this->assertRefused(fn () => $this->repairs->submit($job), 'Chưa cài tỷ lệ');
    }

    public function test_decisions_cannot_be_rewritten(): void
    {
        $this->approved();
        $this->expectException(QueryException::class);
        DB::table('repair_approvals')->update(['amount' => 1]);
    }

    // --- Màn hình

    public function test_whole_flow_from_the_screens(): void
    {
        $ops = User::factory()->role(Role::VanHanh)->create();
        $accountant = User::factory()->role(Role::KeToan)->create();

        $this->as($ops);
        Livewire::test(CreateRepair::class)
            ->set('data.options', $this->twoOptions())
            ->fillForm(['property_id' => $this->property->id, 'title' => 'Cải tạo dãy trọ', 'reason' => 'Mái thấm'])
            ->call('create')->assertHasNoFormErrors();
        $job = RepairJob::sole();
        $this->as($this->ownerUser);
        Livewire::test(OwnerList::class)->assertCanNotSeeTableRecords([$job]);
        $this->get("/chu-nha/sua-chua/{$job->id}")->assertNotFound();

        $this->as($ops);
        Livewire::test(ViewRepair::class, ['record' => $job->id])->callAction('submit')->assertHasNoActionErrors();
        $this->get("/quan-tri/sua-chua/{$job->id}/edit")->assertForbidden();

        $this->as($this->ownerUser);
        $this->assertSame(1, $this->ownerUser->notifications()->count());
        $option = $job->currentOptions()->first();
        Livewire::test(OwnerView::class, ['record' => $job->id])
            ->assertSee('86.100.000 đ')->assertSee('153.300.000 đ')->assertSee('Khoảng 4,9 tháng')
            ->callAction('approve', [])->assertHasActionErrors(['option_id'])
            ->setActionData(['option_id' => $option->id])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(Status::ChoUng, $job->refresh()->status);

        $this->as($accountant);
        Livewire::test(ViewRepair::class, ['record' => $job->id])->assertActionHidden('start')
            ->callAction('receiveAdvance', ['bank_ref' => 'FT1'])->assertHasNoActionErrors();
        $this->as($ops);
        Livewire::test(ViewRepair::class, ['record' => $job->id])->assertActionHidden('expense')->callAction('start')->assertHasNoActionErrors();
        $this->as($accountant);
        Livewire::test(ViewRepair::class, ['record' => $job->id])
            ->callAction('expense', ['vendor' => 'Thợ Ba', 'amount' => 80_000_000, 'bank_ref' => 'CK1'])->assertHasActionErrors(['receipt'])
            ->setActionData(['receipt' => UploadedFile::fake()->image('hoa-don.png')])->callMountedAction()->assertHasNoActionErrors();
        $receipt = RepairExpense::sole()->documents()->sole();
        Storage::disk(Document::DISK)->assertExists($receipt->path);
        $this->as($ops);
        Livewire::test(ViewRepair::class, ['record' => $job->id])->callAction('complete')->assertHasNoActionErrors();

        $this->as($this->ownerUser);
        Livewire::test(OwnerView::class, ['record' => $job->id])->assertSee('Thợ Ba')->assertSee('2.100.000 đ')->assertActionVisible('keepSurplus');
        $this->get($receipt->temporaryUrl())->assertOk();
        $this->as(User::factory()->role(Role::ChuNha)->create());
        $this->get($receipt->temporaryUrl())->assertForbidden();
        $this->get("/chu-nha/sua-chua/{$job->id}")->assertNotFound();
        Livewire::test(OwnerList::class)->assertCanNotSeeTableRecords([$job]);

        $this->as($accountant);
        Livewire::test(ViewRepair::class, ['record' => $job->id])->callAction('refund', ['bank_ref' => 'FT9'])->assertHasNoActionErrors()->assertActionHidden('refund');
        $this->assertSame(0, $this->repairs->held($job));
    }

    public function test_edit_form_loads_and_makes_a_new_version(): void
    {
        $job = $this->repairs->submit($this->draft());
        $this->as($this->ownerUser);
        Livewire::test(OwnerView::class, ['record' => $job->id])->callAction('requestChange', ['note' => 'Rẻ hơn'])->assertHasNoActionErrors();
        $this->as($this->director);
        $form = Livewire::test(EditRepair::class, ['record' => $job->id]);
        $this->assertCount(2, $form->get('data.options'));
        $form->call('save')->assertHasNoFormErrors();
        $this->assertSame([2, Status::Nhap, 82_000_000], [$job->refresh()->version, $job->status, $job->currentOptions()->first()->cost()]);
    }

    public function test_reserve_limit_and_reserve_money_from_the_owner_page(): void
    {
        $owner = $this->property->owner;
        Livewire::test(EditOwner::class, ['record' => $owner->id])->fillForm(['reserve_limit' => 3_000_000])->call('save')->assertHasNoFormErrors();
        $this->as(User::factory()->role(Role::VanHanh)->create());
        Livewire::test(EditOwner::class, ['record' => $owner->id])->set('data.reserve_limit', 99_000_000)->call('save');
        $this->assertSame(3_000_000, $owner->refresh()->reserve_limit);
        Livewire::test(ViewOwner::class, ['record' => $owner->id])->assertActionHidden('receiveReserve');

        $this->as($this->director);
        Livewire::test(ViewOwner::class, ['record' => $owner->id])->callAction('receiveReserve', ['amount' => 5_000_000, 'bank_ref' => 'Q1'])->assertHasNoActionErrors();
        $this->assertSame(5_000_000, $this->balance(Account::OwnerReserve));
        Livewire::test(ListRepairs::class)->callAction('emergency', ['property_id' => $this->property->id, 'title' => 'Vỡ ống', 'reason' => 'Ngập'])->assertHasNoActionErrors();
        $job = RepairJob::sole();
        $expense = $this->spend($job, 1_000_000, 'e1');
        Livewire::test(ExpensesRelationManager::class, ['ownerRecord' => $job, 'pageClass' => ViewRepair::class])
            ->callTableAction('reverse', $expense, ['reason' => 'Nhầm'])->assertHasNoTableActionErrors();
        $this->assertSame(5_000_000, $this->balance(Account::OwnerReserve));
    }

    public function test_pages_follow_roles(): void
    {
        $job = $this->draft();
        foreach ([[Role::GiamDoc, 200, 200], [Role::VanHanh, 200, 200], [Role::KeToan, 200, 403], [Role::ChuNha, 403, 403]] as [$role, $view, $edit]) {
            $this->as(User::factory()->role($role)->create());
            $this->get('/quan-tri/sua-chua')->assertStatus($view);
            $this->get("/quan-tri/sua-chua/{$job->id}")->assertStatus($view);
            $this->get('/quan-tri/sua-chua/create')->assertStatus($edit);
            $this->get("/quan-tri/sua-chua/{$job->id}/edit")->assertStatus($edit);
        }
    }
}
