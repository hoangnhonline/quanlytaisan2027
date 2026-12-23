<?php

namespace Tests\Feature;

use App\Billing\InvoiceService;
use App\Billing\LeaseService;
use App\Enums\CommissionKind;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\LedgerAccount as Account;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Exceptions\BusinessException;
use App\Filament\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Leases\Pages\CreateLease;
use App\Filament\Resources\Leases\Pages\ViewLease;
use App\Filament\Resources\Tenants\Pages\ViewTenant;
use App\Filament\Widgets\WorkOverview;
use App\Ledger\Ledger;
use App\Models\CommissionRule;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\LedgerTransaction;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private Property $property;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 09:00');
        $this->login(Role::GiamDoc);
        $this->property = Property::factory()->create(['type' => PropertyType::NhaTro]);
        $this->property->createUnits(2);
        $this->tenant = Tenant::create(['name' => 'Chị Oanh']);
        $this->rate(10);
    }

    private function login(Role $role): User
    {
        $this->flushSession();
        $user = User::factory()->role($role)->create();
        $this->actingAs($user);

        return $user;
    }

    private function rate(float $percent): void
    {
        CommissionRule::create(['owner_id' => $this->property->owner_id, 'kind' => CommissionKind::ChoThue, 'percent' => $percent, 'effective_from' => '2026-01-01', 'created_by' => auth()->id()]);
    }

    private function data(array $extra = []): array
    {
        return [
            'unit_id' => $this->property->units()->first()->id, 'tenant_id' => $this->tenant->id,
            'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'rent' => 12_000_000, 'deposit' => 12_000_000, 'due_day' => 5, ...$extra,
        ];
    }

    private function lease(array $extra = []): Lease
    {
        return app(LeaseService::class)->create($this->data($extra))->refresh();
    }

    private function metered(array $extra = []): Lease
    {
        return $this->lease(['electricity_price' => 3_500, 'water_price' => 15_000, 'electricity_start' => 1875, 'water_start' => 142, ...$extra]);
    }

    private function invoices(): InvoiceService
    {
        return app(InvoiceService::class);
    }

    private function pay(Invoice $invoice, int $amount, string $key, ?string $ref = null): Payment
    {
        return $this->invoices()->recordPayment($invoice, $amount, CarbonImmutable::now(), $ref ?? "FT-{$key}", $key);
    }

    private function balance(Account $account): int
    {
        return app(Ledger::class)->balance($account);
    }

    private function assertRefused(callable $action, string $message): void
    {
        $before = [Payment::count(), LedgerTransaction::count(), Lease::count()];

        try {
            $action();
        } catch (BusinessException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertSame($before, [Payment::count(), LedgerTransaction::count(), Lease::count()]);

            return;
        }

        $this->fail("Đáng lẽ phải từ chối: {$message}");
    }

    // --- Hợp đồng

    public function test_lease_snapshots_the_rate_and_occupies_the_unit(): void
    {
        $lease = $this->lease();
        $this->rate(20);

        $this->assertSame('10.00', $lease->refresh()->rental_percent);
        $this->assertSame(UnitStatus::DangThue, $lease->unit->status);
        $this->assertSame('20.00', $this->lease(['unit_id' => $this->property->units()->skip(1)->first()->id])->rental_percent);
    }

    public function test_lease_without_a_rate_is_refused(): void
    {
        $other = Property::factory()->create();
        $other->createUnits();

        $this->assertRefused(fn () => $this->lease(['unit_id' => $other->units()->sole()->id]), 'Chưa cài tỷ lệ');
    }

    public function test_overlapping_leases_are_refused_but_back_to_back_is_fine(): void
    {
        $this->lease();

        $this->assertRefused(fn () => $this->lease(['start_date' => '2027-12-31', 'end_date' => '2028-12-30']), 'Trùng ngày với hợp đồng');
        $this->assertRefused(fn () => $this->lease(['start_date' => '2026-06-01', 'end_date' => '2028-06-01']), 'Trùng ngày');
        $next = $this->lease(['start_date' => '2028-01-01', 'end_date' => '2028-12-31']);
        $this->assertSame(UnitStatus::DangThue, $next->unit->status);
    }

    public function test_invalid_terms_are_refused(): void
    {
        $this->assertRefused(fn () => $this->lease(['end_date' => '2027-01-20']), 'từ một tháng trở lên');
        $this->assertRefused(fn () => $this->lease(['billing_from' => '2026-12-01']), 'thu tiền phải nằm trong');
        $this->assertRefused(fn () => $this->lease(['rent_steps' => [['from_date' => '2028-06-01', 'rent' => 1]]]), 'Mốc tăng giá');
        $this->property->units()->first()->update(['status' => UnitStatus::Ngung]);
        $this->assertRefused(fn () => $this->lease(), 'ngừng sử dụng');
    }

    public function test_deposit_is_held_separately_and_capped(): void
    {
        $lease = $this->lease();
        $service = app(LeaseService::class);
        $now = CarbonImmutable::now();

        $service->receiveDeposit($lease, 10_000_000, $now, 'FT1', 'a');
        $service->receiveDeposit($lease, 10_000_000, $now, 'FT1', 'a');
        $this->assertSame(10_000_000, $service->depositHeld($lease));
        $this->assertRefused(fn () => $service->receiveDeposit($lease, 2_000_001, $now, 'FT2', 'b'), 'vượt quá phần cọc');
        $this->assertRefused(fn () => $service->cancel($lease), 'không hủy được');
        $this->assertRefused(fn () => $service->refundDeposit($lease, 10_000_001, $now, 'FT3', 'c'), 'Tiền cọc đang giữ');
        $service->refundDeposit($lease, 10_000_000, $now, 'FT4', 'd');
        $this->assertSame(0, $this->balance(Account::Bank));
        $this->assertSame(0, $this->balance(Account::FeeIncome));
    }

    // --- Hóa đơn

    public function test_invoices_are_generated_once_for_every_started_period(): void
    {
        $this->travelTo('2027-03-10');
        $lease = $this->lease(['rent_steps' => [['from_date' => '2027-03-01', 'rent' => 13_000_000]]]);

        $this->assertSame(3, $this->invoices()->generateDue());
        $this->assertSame(0, $this->invoices()->generateDue());
        $this->assertSame([12_000_000, 12_000_000, 13_000_000], $lease->invoices()->orderBy('period_start')->pluck('total')->all());
        $this->assertSame('2027-03-05', $lease->invoices()->latest('period_start')->first()->due_date->toDateString());
    }

    public function test_old_lease_only_bills_from_the_chosen_period(): void
    {
        $this->lease(['start_date' => '2026-02-01', 'end_date' => '2027-01-31', 'billing_from' => '2027-01-01']);

        $this->assertSame(1, $this->invoices()->generateDue());
        $this->assertSame('2027-01-01', Invoice::sole()->period_start->toDateString());
    }

    /** @return list<array{string, string, int, list<string>}> bắt đầu, kết thúc, ngày thu, [đầu kỳ|cuối kỳ|hạn|tiền] */
    public static function periods(): array
    {
        return [
            // Kỳ tính từ ngày bắt đầu, ngày thu 5 rơi vào tháng sau.
            ['2027-09-15', '2027-11-14', 5, ['09-15|10-14|10-05|3000000', '10-15|11-14|11-05|3000000']],
            // Bắt đầu ngày 31: tháng 2 không bị nhảy hay chồng ngày.
            ['2027-01-31', '2027-03-30', 31, ['01-31|02-27|01-31|3000000', '02-28|03-30|02-28|3000000']],
            // Kỳ cuối lẻ: 10 trên 30 ngày.
            ['2027-10-01', '2027-11-10', 1, ['10-01|10-31|10-01|3000000', '11-01|11-10|11-01|1000000']],
        ];
    }

    #[DataProvider('periods')]
    public function test_period_boundaries(string $start, string $end, int $dueDay, array $expected): void
    {
        $lease = $this->lease(['start_date' => $start, 'end_date' => $end, 'due_day' => $dueDay, 'rent' => 3_000_000]);
        $this->invoices()->generateDue(CarbonImmutable::parse('2028-12-31'));

        $this->assertSame($expected, $lease->invoices()->orderBy('period_start')->get()->map(fn (Invoice $i) => implode('|', [
            $i->period_start->format('m-d'), $i->period_end->format('m-d'), $i->due_date->format('m-d'), $i->total,
        ]))->all());
    }

    public function test_readings_carry_over_and_set_the_total(): void
    {
        $this->travelTo('2027-02-10');
        $lease = $this->metered();
        $this->invoices()->generateDue();
        [$jan, $feb] = $lease->invoices()->orderBy('period_start')->get()->all();

        $this->assertSame(InvoiceStatus::ChoChiSo, $jan->status);
        $this->assertRefused(fn () => $this->pay($jan, 1, 'x'), 'Chờ nhập chỉ số');
        $this->assertRefused(fn () => $this->invoices()->enterReadings($feb, ['dien' => 2100, 'nuoc' => 160]), 'kỳ trước');
        $this->assertRefused(fn () => $this->invoices()->enterReadings($jan, ['dien' => 1874, 'nuoc' => 151]), 'không được nhỏ hơn');
        $this->assertRefused(fn () => $this->invoices()->enterReadings($jan, ['dien' => 1900]), 'Thiếu chỉ số');

        $jan = $this->invoices()->enterReadings($jan, ['dien' => 2041, 'nuoc' => 151]);
        $this->assertSame(12_716_000, $jan->total); // 166 kWh × 3.500 + 9 m³ × 15.000
        $jan = $this->invoices()->enterReadings($jan, ['dien' => 2042, 'nuoc' => 151]);
        $this->assertSame(12_719_500, $jan->total);

        $feb = $this->invoices()->enterReadings($feb, ['dien' => 2142, 'nuoc' => 151]);
        $this->assertSame(12_350_000, $feb->total);
        $this->assertRefused(fn () => $this->invoices()->enterReadings($jan, ['dien' => 2050, 'nuoc' => 151]), 'Kỳ sau đã nhập');
    }

    // --- Thu tiền

    private function readyInvoice(): Invoice
    {
        $lease = $this->metered();
        $this->invoices()->generateDue();

        return $this->invoices()->enterReadings($lease->invoices()->sole(), ['dien' => 2041, 'nuoc' => 151]);
    }

    public function test_full_payment_matches_the_design_numbers(): void
    {
        $invoice = $this->readyInvoice();
        $this->pay($invoice, 12_716_000, 'a');

        $this->assertSame(InvoiceStatus::DaThu, $invoice->refresh()->status);
        $this->assertSame([12_716_000, 10_800_000, 716_000, 1_200_000], array_map($this->balance(...), [Account::Bank, Account::OwnerRent, Account::Utility, Account::FeeIncome]));
    }

    public function test_partial_payments_cover_utilities_first_and_fees_add_up_exactly(): void
    {
        CommissionRule::query()->insert(['owner_id' => $this->property->owner_id, 'kind' => 'cho_thue', 'percent' => 7.77, 'effective_from' => '2026-06-01', 'created_by' => auth()->id()]);
        $invoice = $this->readyInvoice();

        $first = $this->pay($invoice, 500_000, 'a');
        $this->assertSame([500_000, 0, 0], [$first->utility_amount, $first->rent_amount, $first->fee_amount]);
        $second = $this->pay($invoice, 1_216_003, 'b');
        $this->assertSame([216_000, 1_000_003], [$second->utility_amount, $second->rent_amount]);
        $this->assertSame(InvoiceStatus::ThuMotPhan, $invoice->refresh()->status);
        $this->pay($invoice, 3_333_331, 'c');
        $this->pay($invoice, $invoice->refresh()->remaining(), 'd');

        $this->assertSame(InvoiceStatus::DaThu, $invoice->refresh()->status);
        $this->assertSame(932_400, $this->balance(Account::FeeIncome)); // đúng 7,77% của 12.000.000
        $this->assertSame(0, $invoice->remaining());
    }

    public function test_double_click_reused_reference_and_overpayment(): void
    {
        $invoice = $this->readyInvoice();
        $payment = $this->pay($invoice, 5_000_000, 'a', 'FT99');

        $this->assertTrue($payment->is($this->pay($invoice, 5_000_000, 'a', 'FT99')));
        $this->assertSame(5_000_000, $invoice->refresh()->paid);
        $this->assertRefused(fn () => $this->pay($invoice, 1_000, 'b', ' FT99 '), 'đã ghi cho hóa đơn');
        $this->assertRefused(fn () => $this->pay($invoice, 7_716_001, 'c'), 'không quá 7.716.000');
        $this->assertRefused(fn () => $this->pay($invoice, 1, 'd', ' '), 'mã giao dịch ngân hàng');
        $this->assertRefused(fn () => $this->invoices()->enterReadings($invoice, ['dien' => 3000, 'nuoc' => 200]), 'không sửa chỉ số');
    }

    public function test_reversed_payment_reopens_the_invoice_and_frees_the_reference(): void
    {
        $invoice = $this->readyInvoice();
        $payment = $this->pay($invoice, 12_716_000, 'a', 'FT99');
        $this->invoices()->reversePayment($payment, 'Nhầm khách');
        $this->invoices()->reversePayment($payment->refresh(), 'Bấm lại');

        $this->assertSame([InvoiceStatus::ChoThu, 0], [$invoice->refresh()->status, $invoice->paid]);
        $this->assertSame(0, $this->balance(Account::Bank));
        $this->assertSame(2, LedgerTransaction::count());

        $this->pay($invoice, 12_716_000, 'b', 'FT99');
        $this->assertSame(1_200_000, $this->balance(Account::FeeIncome));
    }

    public function test_payment_already_passed_to_the_owner_cannot_be_reversed(): void
    {
        $payment = $this->pay($this->readyInvoice(), 12_716_000, 'a');
        app(\App\Ledger\MoneyFlows::class)->payOwner($this->property->owner, 10_800_000, 'out');

        $this->assertRefused(fn () => $this->invoices()->reversePayment($payment, 'Nhầm'), 'Tiền thuê của chủ nhà');
        $this->assertNull($payment->refresh()->reversed_at);
    }

    // --- Kết thúc

    public function test_early_end_prorates_unpaid_and_cancels_future_invoices(): void
    {
        $lease = $this->lease(['rent' => 3_100_000]);
        $this->invoices()->generateDue(CarbonImmutable::parse('2027-02-01'));
        app(LeaseService::class)->end($lease, CarbonImmutable::parse('2027-01-20'));
        [$jan, $feb] = $lease->invoices()->orderBy('period_start')->get()->all();

        $this->assertSame([2_000_000, '2027-01-20', InvoiceStatus::ChoThu], [$jan->total, $jan->period_end->toDateString(), $jan->status]);
        $this->assertSame(InvoiceStatus::Huy, $feb->status);
        $this->assertSame(0, $this->invoices()->generateDue(CarbonImmutable::parse('2027-06-01')));

        $this->lease(['start_date' => '2027-01-21', 'end_date' => '2027-12-31']);
    }

    public function test_early_end_keeps_a_period_already_paid(): void
    {
        $lease = $this->lease();
        $this->invoices()->generateDue(CarbonImmutable::parse('2027-02-01'));
        [$jan, $feb] = $lease->invoices()->orderBy('period_start')->get()->all();
        $this->pay($jan, 12_000_000, 'a');
        app(LeaseService::class)->end($lease, CarbonImmutable::parse('2027-01-25'));
        $this->assertSame(12_000_000, $jan->refresh()->total);

        $other = $this->lease(['unit_id' => $this->property->units()->skip(1)->first()->id]);
        $this->invoices()->generateDue(CarbonImmutable::parse('2027-02-01'));
        $this->pay($other->invoices()->latest('period_start')->first(), 1_000_000, 'b');
        $this->assertRefused(fn () => app(LeaseService::class)->end($other, CarbonImmutable::parse('2027-01-25')), 'đã thu tiền');
    }

    public function test_daily_task_closes_expired_leases_and_frees_units(): void
    {
        $lease = $this->lease(['end_date' => '2027-03-31']);
        $future = $this->lease(['start_date' => '2027-06-01', 'end_date' => '2028-05-31']);

        $this->travelTo('2027-04-01 05:30');
        auth()->forgetGuards();
        $this->artisan('app:hang-ngay')->assertSuccessful();
        $this->assertSame([LeaseStatus::KetThuc, UnitStatus::Trong], [$lease->refresh()->status, $lease->unit->refresh()->status]);
        $this->assertSame(3, $lease->invoices()->count());

        $this->travelTo('2027-06-01 05:30');
        $this->artisan('app:hang-ngay')->assertSuccessful();
        $this->assertSame(UnitStatus::DangThue, $future->unit->refresh()->status);
    }

    // --- Màn hình

    public function test_whole_flow_from_the_screens(): void
    {
        $this->login(Role::VanHanh);
        Livewire::test(CreateLease::class)
            ->fillForm([...$this->data(), 'electricity_price' => 3_500, 'water_price' => 15_000, 'billing_from' => '2027-01-01'])
            ->fillForm(['electricity_start' => 1875, 'water_start' => 142])
            ->call('create')->assertHasNoFormErrors();
        $lease = Lease::sole();
        Livewire::test(CreateLease::class)->fillForm([...$this->data(), 'billing_from' => '2027-01-01'])->call('create')->assertNotified();
        $this->assertSame(1, Lease::count());

        Livewire::test(ListInvoices::class)->callAction('generate');
        $invoice = Invoice::sole();
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('readings', ['dien' => 2041, 'nuoc' => 151])->assertHasNoActionErrors()
            ->assertSee('12.716.000 đ')->assertSee('1875 → 2041')
            ->assertActionHidden('pay');
        Livewire::test(ViewLease::class, ['record' => $lease->id])->assertActionHidden('receiveDeposit')->assertActionVisible('end');

        $this->login(Role::KeToan);
        Livewire::test(ViewLease::class, ['record' => $lease->id])->assertActionHidden('end')->assertActionHidden('cancel')
            ->callAction('receiveDeposit', ['bank_ref' => 'FT1'])->assertHasNoActionErrors()->assertActionHidden('receiveDeposit');
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertActionHidden('readings')
            ->callAction('pay', ['amount' => 12_716_000, 'bank_ref' => 'FT2'])->assertHasNoActionErrors()->assertActionHidden('pay');
        $this->assertSame(InvoiceStatus::DaThu, $invoice->refresh()->status);
        $this->assertSame(24_716_000, $this->balance(Account::Bank));

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => ViewInvoice::class])
            ->callTableAction('reverse', Payment::sole(), ['reason' => 'Nhầm'])->assertHasNoTableActionErrors();
        $this->assertSame(0, $invoice->refresh()->paid);
        Livewire::test(WorkOverview::class)->assertSee('12.716.000 đ')->assertSee('1 hóa đơn');
    }

    public function test_pages_follow_roles_and_tenant_papers_are_restricted(): void
    {
        $lease = $this->lease();
        $this->invoices()->generateDue();
        $document = $this->tenant->documents()->create(['kind' => 'tuy_than', 'title' => 'Giấy tờ', 'path' => 'documents/x.png', 'uploaded_by' => auth()->id()]);
        \Illuminate\Support\Facades\Storage::fake(Document::DISK)->put('documents/x.png', 'x');

        foreach ([[Role::GiamDoc, 200, 200, 200], [Role::VanHanh, 200, 200, 403], [Role::KeToan, 200, 403, 200], [Role::ChuNha, 403, 403, 403]] as [$role, $view, $create, $paper]) {
            $this->login($role);
            foreach (['', '/hop-dong', "/hop-dong/{$lease->id}", '/hoa-don', '/hoa-don/'.Invoice::sole()->id, '/khach-thue', "/khach-thue/{$this->tenant->id}"] as $path) {
                $this->get("/quan-tri{$path}")->assertStatus($view);
            }
            $this->get('/quan-tri/hop-dong/create')->assertStatus($create);
            $this->get($document->temporaryUrl())->assertStatus($paper);
        }

        $this->login(Role::VanHanh);
        Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $this->tenant, 'pageClass' => ViewTenant::class])
            ->assertTableActionHidden('open', $document);
    }
}
