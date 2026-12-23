<?php

namespace Tests\Feature;

use App\Billing\InvoiceService;
use App\Billing\LeaseService;
use App\Enums\InvoiceStatus;
use App\Enums\LedgerAccount as Account;
use App\Enums\MoneyOrderStatus as Order;
use App\Enums\Role;
use App\Enums\StatementStatus as Status;
use App\Exceptions\BusinessException;
use App\Filament\ChuNha\Resources\Entries\Pages\ListEntries;
use App\Filament\ChuNha\Resources\Leases\Pages\ListLeases;
use App\Filament\ChuNha\Resources\Properties\Pages\ListProperties;
use App\Filament\ChuNha\Widgets\OwnerOverview;
use App\Filament\Resources\Leases\Pages\ViewLease;
use App\Filament\Resources\MoneyOrders\Pages\ListMoneyOrders;
use App\Filament\Resources\MoneyOrders\Pages\ViewMoneyOrder;
use App\Filament\Resources\Properties\Pages\ViewProperty;
use App\Filament\Resources\Statements\Pages\ListStatements;
use App\Filament\Resources\Statements\Pages\ViewStatement;
use App\Filament\Widgets\CashOverview;
use App\Ledger\Ledger;
use App\Ledger\MoneyFlows;
use App\Models\CommissionRule;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\MoneyOrder;
use App\Models\OwnerStatement;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\User;
use App\Settlement\MoneyOrderService;
use App\Settlement\StatementService;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $accountant;

    private User $ownerUser;

    private Property $property;

    private Lease $lease;

    private MoneyOrderService $orders;

    private StatementService $statements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 09:00');
        $this->director = User::factory()->role(Role::GiamDoc)->create();
        $this->accountant = User::factory()->role(Role::KeToan)->create();
        $this->as($this->director);
        $this->property = $this->makeProperty();
        $this->ownerUser = User::factory()->create(['role' => Role::ChuNha, 'owner_id' => $this->property->owner_id]);
        $this->lease = $this->makeLease($this->property);
        $this->orders = app(MoneyOrderService::class);
        $this->statements = app(StatementService::class);
    }

    private function as(User $user): void
    {
        $this->flushSession();
        $this->actingAs($user->fresh());
        Filament::setCurrentPanel($user->role === Role::ChuNha ? 'chu-nha' : 'quan-tri');
    }

    private function makeProperty(): Property
    {
        $property = Property::factory()->create();
        $property->createUnits();
        CommissionRule::create(['owner_id' => $property->owner_id, 'kind' => 'cho_thue', 'percent' => 10, 'effective_from' => '2026-01-01', 'created_by' => $this->director->id]);

        return $property;
    }

    private function makeLease(Property $property): Lease
    {
        $lease = app(LeaseService::class)->create([
            'unit_id' => $property->units()->sole()->id, 'tenant_id' => Tenant::create(['name' => 'Chị Oanh '.$property->id, 'phone' => '0909123456'])->id,
            'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'rent' => 12_000_000, 'deposit' => 12_000_000, 'due_day' => 5,
        ]);
        app(LeaseService::class)->receiveDeposit($lease, 12_000_000, CarbonImmutable::now(), "COC-{$lease->id}", "coc-{$lease->id}");
        app(InvoiceService::class)->generateDue();

        return $lease;
    }

    private function payRent(?Lease $lease = null, int $amount = 12_000_000, string $key = 'r1', ?string $at = null): Payment
    {
        $invoice = ($lease ?? $this->lease)->invoices()->unpaid()->orderBy('period_start')->first();

        return app(InvoiceService::class)->recordPayment($invoice, $amount, CarbonImmutable::parse($at ?? now()), "FT-{$key}", $key);
    }

    private function balance(Account $account): int
    {
        return app(Ledger::class)->balance($account);
    }

    private function build(string $month = '2027-01-01'): OwnerStatement
    {
        return $this->statements->build($this->property->owner, CarbonImmutable::parse($month))->refresh();
    }

    private function requestPayout(OwnerStatement $statement, int $amount): MoneyOrder
    {
        $this->as($this->accountant);

        return $this->orders->requestPayout($statement, $amount);
    }

    private function approve(MoneyOrder $order): MoneyOrder
    {
        $this->as($this->director);

        return $this->orders->approve($order);
    }

    private function closeMonth(string $month = '2027-01-01', string $ref = 'CK1'): MoneyOrder
    {
        $statement = $this->build($month);
        $order = $this->approve($this->requestPayout($statement, $this->orders->payable($statement)));

        return $order->amount ? $this->orders->pay($order, CarbonImmutable::now(), $ref) : $order;
    }

    private function assertRefused(callable $action, string $message, string $class = BusinessException::class): void
    {
        $before = [LedgerTransaction::count(), MoneyOrder::pluck('status', 'id')->all(), OwnerStatement::pluck('status', 'id')->all()];

        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e, $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertEquals($before, [LedgerTransaction::count(), MoneyOrder::pluck('status', 'id')->all(), OwnerStatement::pluck('status', 'id')->all()]);

            return;
        }

        $this->fail("Đáng lẽ phải từ chối: {$message}");
    }

    public function test_month_is_settled_and_paid_with_the_design_numbers(): void
    {
        $this->payRent();
        $statement = $this->build();
        $this->assertSame([Status::Nhap, 0, 10_800_000], [$statement->status, $statement->opening_balance, $statement->closing_balance]);

        $order = $this->requestPayout($statement, 10_800_000);
        $this->assertSame([Status::ChoDuyet, Order::ChoDuyet], [$statement->refresh()->status, $order->status]);
        $this->assertRefused(fn () => $this->orders->pay($order, CarbonImmutable::now(), 'X'), 'Chờ duyệt');

        $order = $this->approve($order);
        $this->assertSame([Status::DaChot, Order::DaDuyet, 10_800_000], [$statement->refresh()->status, $order->status, $this->balance(Account::OwnerRent)]);
        $this->assertSame(1, $this->ownerUser->notifications()->count());

        $this->as($this->accountant);
        $order = $this->orders->pay($order, CarbonImmutable::now(), 'CK1');
        $this->assertSame([Order::DaXong, 0, 13_200_000, 1_200_000], [$order->status, $this->balance(Account::OwnerRent), $this->balance(Account::Bank), $this->balance(Account::FeeIncome)]);
        $this->assertRefused(fn () => $this->orders->pay($order, CarbonImmutable::now(), 'CK2'), 'Đã xong');
        $this->artisan('app:kiem-tra-so-cai')->assertSuccessful();
    }

    public function test_late_entries_go_to_the_next_statement_and_closed_ones_never_change(): void
    {
        $this->payRent();
        $first = $this->closeMonth()->statement;
        $report = $this->statements->report($first->refresh());

        $this->travelTo('2027-02-10 09:00');
        app(InvoiceService::class)->generateDue();
        // Tiền tháng 1 của khách nhưng kế toán ghi trễ, mang ngày tháng 1.
        app(MoneyFlows::class)->receiveRent($this->property, 1_000_000, 0, '10.00', 'late', at: CarbonImmutable::parse('2027-01-20'));
        $this->payRent(key: 'r2');

        $this->assertRefused(fn () => $this->build('2027-01-01'), 'đã gửi duyệt hoặc đã chốt');
        $second = $this->build('2027-02-01');

        $this->assertEquals($report['sections'], $this->statements->report($first->refresh())['sections']);
        // Mọi bút toán của chủ nhà nằm trong đúng một kỳ, kể cả lần chuyển tiền kỳ trước.
        $this->assertSame(LedgerEntry::whereIn('account', LedgerEntry::OWNER_ACCOUNTS)->count(), DB::table('owner_statement_entries')->count());
        $this->assertSame([10_800_000, 11_700_000], [$second->opening_balance, $second->closing_balance]);
        $this->assertSame($this->balance(Account::OwnerRent), $second->closing_balance);
        $this->artisan('app:kiem-tra-so-cai')->assertSuccessful();
    }

    public function test_months_are_closed_in_order_and_draft_can_be_rebuilt(): void
    {
        $this->payRent(amount: 5_000_000);
        $draft = $this->build();
        $this->payRent(amount: 7_000_000, key: 'r2');
        $this->assertSame(4_500_000, $draft->refresh()->closing_balance);
        $this->assertSame([$draft->id, 10_800_000], [($again = $this->build())->id, $again->closing_balance]);

        $this->assertRefused(fn () => $this->build('2027-02-01'), 'Chưa đến tháng này');
        $this->travelTo('2027-02-10 09:00');
        $this->assertRefused(fn () => $this->build('2027-02-01'), 'Hãy chốt kỳ 01/2027 trước');
        $this->assertRefused(fn () => $this->build('2026-12-01'), 'không lập kỳ trước đó được');
    }

    public function test_an_unpaid_approved_order_is_never_paid_twice(): void
    {
        $this->payRent();
        $statement = $this->build();
        $order = $this->approve($this->requestPayout($statement, 10_800_000));

        $this->travelTo('2027-02-10 09:00');
        app(InvoiceService::class)->generateDue();
        $this->payRent(key: 'r2');
        $next = $this->build('2027-02-01');
        $this->assertSame([21_600_000, 10_800_000], [$next->closing_balance, $this->orders->payable($next)]);
        $this->as($this->accountant);
        $this->assertRefused(fn () => $this->orders->requestPayout($next, 10_800_001), 'tối đa 10.800.000');

        // Hủy lệnh cũ thì toàn bộ tiền chuyển ở kỳ mới.
        $this->orders->cancel($order);
        $this->assertSame(Status::DaChot, $statement->refresh()->status);
        $this->assertSame(21_600_000, $this->orders->payable($next));
    }

    public function test_rejected_or_cancelled_order_reopens_the_statement(): void
    {
        $this->payRent();
        $statement = $this->build();
        $order = $this->requestPayout($statement, 10_000_000);
        $this->assertRefused(fn () => $this->orders->requestPayout($statement, 1), 'đã gửi duyệt');
        $this->as($this->director);
        $this->orders->reject($order, 'Sai số tiền');
        $this->assertSame([Status::Nhap, 0], [$statement->refresh()->status, $this->ownerUser->notifications()->count()]);

        $order = $this->requestPayout($statement, 0);
        $this->orders->cancel($order);
        $order = $this->approve($this->requestPayout($statement->refresh(), 0));
        $this->assertSame([Order::DaXong, Status::DaChot, 10_800_000], [$order->status, $statement->refresh()->status, $this->balance(Account::OwnerRent)]);
    }

    public function test_two_different_people_are_required(): void
    {
        $this->payRent();
        $statement = $this->build();
        $this->assertRefused(fn () => $this->orders->requestPayout($statement, 1), '', AuthorizationException::class);
        $order = $this->requestPayout($statement, 1_000_000);
        $this->assertRefused(fn () => $this->orders->approve($order), '', AuthorizationException::class);

        // Kế toán được lên giám đốc vẫn không duyệt đề nghị của chính mình.
        $this->accountant->update(['role' => Role::GiamDoc]);
        $this->as($this->accountant);
        $this->assertRefused(fn () => $this->orders->approve($order), 'không tự duyệt được');
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('money_orders')->where('id', $order->id)->update(['decided_by' => $this->accountant->id]);
    }

    public function test_returned_transfer_can_be_sent_again(): void
    {
        $this->payRent();
        $order = $this->closeMonth();
        $order = $this->orders->reverse($order, 'Sai số tài khoản');
        $this->assertSame([Order::DaDuyet, 10_800_000, null], [$order->status, $this->balance(Account::OwnerRent), $order->bank_ref]);
        $order = $this->orders->pay($order, CarbonImmutable::now(), 'CK2');
        $this->assertSame([Order::DaXong, 0], [$order->status, $this->balance(Account::OwnerRent)]);

        $this->orders->reverse($order, 'Trả lại lần nữa');
        $this->assertSame(10_800_000, $this->balance(Account::OwnerRent));
        $this->artisan('app:kiem-tra-so-cai')->assertSuccessful();
    }

    public function test_payout_stops_when_the_owner_already_used_the_rent(): void
    {
        $this->payRent();
        $order = $this->approve($this->requestPayout($this->build(), 10_800_000));
        app(MoneyFlows::class)->advanceFromRent($this->property, 1_000_000, 'use', $this->lease);
        $this->assertRefused(fn () => $this->orders->pay($order, CarbonImmutable::now(), 'CK1'), 'không còn đủ');
    }

    public function test_company_revenue_is_withdrawn_across_owners_up_to_what_was_earned(): void
    {
        $this->payRent();
        $other = $this->makeLease($this->makeProperty());
        $this->payRent($other, 6_000_000, 'o1');
        $this->as($this->accountant);
        $this->assertSame(1_800_000, $this->orders->withdrawable());
        $this->assertRefused(fn () => $this->orders->requestWithdrawal(1_800_001, 'x'), 'không quá 1.800.000');
        $order = $this->orders->requestWithdrawal(1_500_000, 'Tháng 1');
        $this->assertSame(300_000, $this->orders->withdrawable());
        $bank = $this->balance(Account::Bank);

        $order = $this->orders->pay($this->approve($order), CarbonImmutable::now(), 'RUT1');
        $this->assertSame([300_000, $bank - 1_500_000], [$this->balance(Account::FeeIncome), $this->balance(Account::Bank)]);
        $this->assertSame(2, LedgerTransaction::where('kind', 'revenue_withdrawn')->count());

        $order = $this->orders->reverse($order, 'Ghi nhầm');
        $this->assertSame([1_800_000, $bank, 300_000], [$this->balance(Account::FeeIncome), $this->balance(Account::Bank), $this->orders->withdrawable()]);
        $this->artisan('app:kiem-tra-so-cai')->assertSuccessful();
    }

    public function test_deposit_pays_a_debt_like_a_tenant_payment(): void
    {
        $this->payRent(amount: 7_000_000);
        $invoice = $this->lease->invoices()->sole();
        $this->as($this->accountant);
        $this->assertRefused(fn () => $this->orders->requestDeduction($this->lease, 5_000_001, 'Nợ', $invoice), 'không quá 5.000.000');
        $order = $this->orders->requestDeduction($this->lease, 5_000_000, 'Khách còn nợ', $invoice);
        $this->assertRefused(fn () => $this->orders->requestDeduction($this->lease, 1, 'Nợ', $invoice), 'không quá 0');
        $bank = $this->balance(Account::Bank);
        $order = $this->approve($order);

        $this->assertSame([InvoiceStatus::DaThu, 7_000_000, 10_800_000, 1_200_000, $bank], [
            $invoice->refresh()->status, $this->balance(Account::Deposit), $this->balance(Account::OwnerRent), $this->balance(Account::FeeIncome), $this->balance(Account::Bank),
        ]);
        $this->assertRefused(fn () => app(InvoiceService::class)->reversePayment($order->payment, 'x'), 'trừ từ tiền cọc');

        $order = $this->orders->reverse($order, 'Khách đã chuyển khoản');
        $this->assertSame([Order::DaDao, InvoiceStatus::ThuMotPhan, 12_000_000, 6_300_000], [$order->status, $invoice->refresh()->status, $this->balance(Account::Deposit), $this->balance(Account::OwnerRent)]);
    }

    public function test_damage_deduction_goes_to_the_owner_without_commission(): void
    {
        $this->as($this->accountant);
        $other = $this->lease->invoices()->sole();
        $order = $this->approve($this->orders->requestDeduction($this->lease, 2_000_000, 'Hỏng máy lạnh'));
        $this->assertSame([Order::DaXong, 10_000_000, 2_000_000, 0], [$order->status, $this->balance(Account::Deposit), $this->balance(Account::OwnerRent), $this->balance(Account::FeeIncome)]);

        $foreign = $this->makeLease($this->makeProperty());
        $this->as($this->accountant);
        $this->assertRefused(fn () => $this->orders->requestDeduction($foreign, 1_000, 'x', $other), 'không thuộc hợp đồng');
        $this->assertRefused(fn () => $this->orders->requestDeduction($this->lease, 10_000_001, 'x'), 'không quá 10.000.000');
        $this->assertSame('Trừ cọc bồi thường chủ nhà', LedgerEntry::where('account', 'owner_rent')->first()->ownerLabel());
    }

    public function test_daily_task_prepares_last_months_drafts(): void
    {
        $this->payRent();
        $this->travelTo('2027-02-01 05:30');
        auth()->logout();
        $this->artisan('app:hang-ngay')->assertSuccessful();
        $this->artisan('app:hang-ngay')->assertSuccessful();
        $statement = OwnerStatement::sole();
        $this->assertSame(['01/2027', Status::Nhap, 10_800_000, null], [$statement->month(), $statement->status, $statement->closing_balance, $statement->created_by]);
    }

    public function test_staff_screens_run_the_whole_flow(): void
    {
        $this->payRent();
        $this->property->owner->update(['bank_account' => 'VCB 0071001234567']);
        $this->as($this->accountant);
        Livewire::test(ListStatements::class)->callAction('build', ['month' => '2027-01-01'])->assertHasNoFormErrors()->assertNotified('Đã lập 1 sao kê');
        $statement = OwnerStatement::sole();
        Livewire::test(ViewStatement::class, ['record' => $statement->id])->assertSee('10.800.000 đ')->assertSee('Hoa hồng công ty')->assertSee('−1.200.000 đ')
            ->callAction('submit', ['amount' => '10800000'])->assertHasNoFormErrors();
        $order = MoneyOrder::sole();
        Livewire::test(ViewMoneyOrder::class, ['record' => $order->id])->assertActionHidden('approve')->assertActionHidden('pay')->assertActionVisible('cancel');

        $this->as($this->director);
        $this->get('/quan-tri/duyet-chi')->assertOk();
        Livewire::test(CashOverview::class)->assertSee('24.000.000 đ')->assertSee('22.800.000 đ');
        Livewire::test(ListMoneyOrders::class)->assertActionHidden('withdraw');
        Livewire::test(ViewMoneyOrder::class, ['record' => $order->id])->assertSee('VCB 0071001234567')->assertActionHidden('cancel')->callAction('approve');

        $this->as($this->accountant);
        Livewire::test(ViewMoneyOrder::class, ['record' => $order->id])->callAction('pay', ['paid_at' => '2027-01-10', 'bank_ref' => 'CK1'])->assertHasNoFormErrors();
        $this->assertSame(Order::DaXong, $order->refresh()->status);
        Livewire::test(ListMoneyOrders::class)->callAction('withdraw', ['amount' => '1200000', 'reason' => 'T1'])->assertHasNoFormErrors();
        Livewire::test(ViewLease::class, ['record' => $this->lease->id])->callAction('deductDeposit', ['invoice_id' => null, 'amount' => '500000', 'reason' => 'Hỏng khóa'])->assertHasNoFormErrors();
        $this->assertSame(3, MoneyOrder::count());
        $this->get("/sao-ke/{$statement->id}/in")->assertOk()->assertSee('mã CK1');

        $this->as(User::factory()->role(Role::VanHanh)->create());
        foreach (['/quan-tri/doi-soat', '/quan-tri/duyet-chi', "/quan-tri/duyet-chi/{$order->id}", "/sao-ke/{$statement->id}/in"] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_utilities_are_paid_only_from_what_tenants_paid(): void
    {
        app(MoneyFlows::class)->receiveRent($this->property, 0, 716_000, '10.00', 'u');
        $this->as($this->accountant);
        Livewire::test(ViewProperty::class, ['record' => $this->property->id])
            ->callAction('payUtilities', ['amount' => '716001', 'paid_at' => '2027-01-10', 'bank_ref' => 'EVN'])->assertHasFormErrors(['amount']);
        Livewire::test(ViewProperty::class, ['record' => $this->property->id])
            ->callAction('payUtilities', ['amount' => '716000', 'paid_at' => '2027-01-10', 'bank_ref' => 'EVN'])->assertHasNoFormErrors();
        $this->assertSame(0, $this->balance(Account::Utility));
    }

    public function test_owner_portal_shows_own_data_and_nothing_of_others(): void
    {
        $this->payRent();
        $mine = $this->closeMonth()->statement;
        $otherProperty = $this->makeProperty();
        $otherLease = $this->makeLease($otherProperty);
        $this->payRent($otherLease, 5_000_000, 'o1');
        $foreign = $this->statements->build($otherProperty->owner, CarbonImmutable::now());

        $this->as($this->ownerUser);
        Livewire::test(OwnerOverview::class)->assertSee('12.000.000 đ')->assertSee('Hoa hồng công ty 1.200.000 đ')->assertSee('10.800.000 đ')->assertSee('1/1');
        Livewire::test(ListProperties::class)->assertCanSeeTableRecords([$this->property])->assertCanNotSeeTableRecords([$otherProperty]);
        Livewire::test(ListLeases::class)->assertCanSeeTableRecords([$this->lease])->assertCanNotSeeTableRecords([$otherLease]);
        Livewire::test(ListEntries::class)->assertCountTableRecords(3)->assertSee('−1.200.000 đ')
            ->filterTable('month', '2026-12-01')->assertCountTableRecords(0);

        $this->get("/chu-nha/tai-san/{$this->property->id}")->assertOk()->assertSee($this->lease->tenant->name)->assertSee('10%');
        $this->get("/chu-nha/hop-dong/{$this->lease->id}")->assertOk()->assertSee('đã thu đủ')->assertDontSee('0909123456');
        $this->get("/chu-nha/sao-ke/{$mine->id}")->assertOk()->assertSee('mã CK1');
        $this->get("/sao-ke/{$mine->id}/in")->assertOk();

        foreach (["/chu-nha/tai-san/{$otherProperty->id}", "/chu-nha/hop-dong/{$otherLease->id}", "/chu-nha/sao-ke/{$foreign->id}"] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->get("/sao-ke/{$foreign->id}/in")->assertForbidden();
        foreach ([[$otherProperty, 'view'], [$otherLease, 'view'], [$this->property, 'update'], [Property::class, 'create'], [Invoice::first(), 'view']] as [$subject, $ability]) {
            $this->assertFalse($this->ownerUser->can($ability, $subject));
        }
    }

    public function test_owner_does_not_see_a_statement_before_approval(): void
    {
        $this->payRent();
        $statement = $this->build();
        $order = $this->requestPayout($statement, 10_800_000);
        $this->as($this->ownerUser);
        $this->get('/chu-nha/sao-ke')->assertOk()->assertSee('Chưa có sao kê nào');
        $this->get("/chu-nha/sao-ke/{$statement->id}")->assertNotFound();
        $this->get("/sao-ke/{$statement->id}/in")->assertForbidden();
        $this->approve($order);
        $this->as($this->ownerUser);
        $this->get("/chu-nha/sao-ke/{$statement->id}")->assertOk()->assertSee('chờ chuyển khoản');
    }

    public function test_forbidden_page_explains_and_lets_you_switch_account(): void
    {
        $this->as($this->director);
        $this->get('/chu-nha')->assertForbidden()->assertSee('chỉ dành cho tài khoản chủ nhà')->assertSee('Đăng xuất để đổi tài khoản');
        $this->post('/doi-tai-khoan', ['cong' => 'chu-nha'])->assertRedirect('/chu-nha/login');
        $this->assertGuest();

        $this->accountant->update(['is_active' => false]);
        $this->as($this->accountant);
        $this->get('/quan-tri')->assertForbidden()->assertSee('đang bị khóa')->assertDontSee('Về trang của tôi');
    }
}
