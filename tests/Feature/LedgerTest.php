<?php

namespace Tests\Feature;

use App\Enums\LedgerAccount as Account;
use App\Enums\LedgerKind as Kind;
use App\Enums\Role;
use App\Exceptions\LedgerException;
use App\Filament\Resources\LedgerTransactions\Pages\ListLedgerTransactions;
use App\Ledger\Ledger;
use App\Ledger\Line;
use App\Ledger\MoneyFlows;
use App\Ledger\Percent;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\LedgerDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use RefreshDatabase;

    private Property $property;

    private Unit $jobA; // Đứng thay cho việc sửa chữa, hợp đồng: các bảng này có ở bước 4 và 5.

    private Unit $jobB;

    private MoneyFlows $flows;

    private Ledger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->role(Role::GiamDoc)->create());
        $this->property = Property::factory()->create();
        $this->jobA = $this->property->units()->create(['name' => 'A']);
        $this->jobB = $this->property->units()->create(['name' => 'B']);
        $this->flows = app(MoneyFlows::class);
        $this->ledger = app(Ledger::class);
    }

    private function assertBalances(array $expected): void
    {
        foreach (Account::cases() as $account) {
            $this->assertSame($expected[$account->value] ?? 0, $this->ledger->balance($account), $account->getLabel());
        }
    }

    private function assertRefused(callable $action, string $message): void
    {
        $before = [LedgerTransaction::count(), LedgerEntry::count()];

        try {
            $action();
        } catch (LedgerException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertSame($before, [LedgerTransaction::count(), LedgerEntry::count()], 'Giao dịch bị từ chối vẫn để lại dấu vết trong sổ.');

            return;
        }

        $this->fail("Đáng lẽ phải từ chối: {$message}");
    }

    public function test_database_reads_fresh_data_after_waiting_for_a_lock(): void
    {
        $level = collect(DB::select("SHOW VARIABLES WHERE Variable_name IN ('transaction_isolation', 'tx_isolation')"))->pluck('Value')->unique()->all();

        $this->assertSame(['READ-COMMITTED'], $level);
    }

    public function test_every_example_in_the_approved_design(): void
    {
        $this->flows->receiveRent($this->property, 12_000_000, 716_000, '10.00', 'thue');
        $this->assertBalances(['bank' => 12_716_000, 'owner_rent' => 10_800_000, 'utility' => 716_000, 'fee_income' => 1_200_000]);

        $this->flows->payOwner($this->property->owner, 10_800_000, 'chuyen');
        $this->flows->receiveAdvance($this->property, 86_100_000, 'ung', $this->jobA);
        $this->flows->payContractor($this->property, 80_000_000, 'thau', $this->jobA);
        $this->flows->chargeRepairFee($this->property, 80_000_000, '5.00', 'phi', $this->jobA);
        $this->assertSame(2_100_000, $this->ledger->balance(Account::OwnerAdvance, $this->property->owner));

        $this->flows->refundAdvance($this->property, 2_100_000, 'hoan', $this->jobA);
        $this->flows->receiveDeposit($this->property, 12_000_000, 'coc', $this->jobB);

        // Ngân hàng = điện nước giữ hộ + cọc + doanh thu công ty.
        $this->assertBalances(['bank' => 17_916_000, 'utility' => 716_000, 'deposit' => 12_000_000, 'fee_income' => 5_200_000]);
        $this->artisan('app:kiem-tra-so-cai')->expectsOutputToContain('Sổ cái cân.')->assertSuccessful();
    }

    public function test_clicking_twice_records_once(): void
    {
        $first = $this->flows->receiveRent($this->property, 12_000_000, 0, '10.00', 'payment:1');
        $second = $this->flows->receiveRent($this->property, 12_000_000, 0, '10.00', 'payment:1');

        $this->assertTrue($first->is($second));
        $this->assertSame(12_000_000, $first->amount);
        $this->assertSame(1, LedgerTransaction::count());
        $this->assertRefused(fn () => $this->flows->receiveRent($this->property, 13_000_000, 0, '10.00', 'payment:1'), 'đã dùng cho một giao dịch khác');
    }

    public function test_money_held_for_others_cannot_be_overspent(): void
    {
        $this->flows->receiveRent($this->property, 10_000_000, 500_000, '10.00', 'thue');
        $owner = $this->property->owner;

        $this->assertRefused(fn () => $this->flows->payOwner($owner, 9_000_001, 'p1'), 'thiếu 1 đ');
        $this->assertRefused(fn () => $this->flows->payUtilities($this->property, 500_001, 'u1'), 'Điện nước thu hộ');
        $this->flows->payOwner($owner, 9_000_000, 'p2');
        $this->flows->payUtilities($this->property, 500_000, 'u2');
        $this->assertBalances(['bank' => 1_000_000, 'fee_income' => 1_000_000]);
    }

    public function test_each_job_only_spends_its_own_advance(): void
    {
        $this->flows->receiveAdvance($this->property, 5_000_000, 'a', $this->jobA);
        $this->flows->receiveAdvance($this->property, 1_000_000, 'b', $this->jobB);

        $this->assertRefused(fn () => $this->flows->payContractor($this->property, 1_500_000, 'c', $this->jobB), 'thiếu 500.000 đ');
        $this->flows->payContractor($this->property, 5_000_000, 'd', $this->jobA);
        $this->assertSame(1_000_000, $this->ledger->balance(Account::OwnerAdvance, source: $this->jobB));
    }

    public function test_one_owners_money_never_covers_another(): void
    {
        $other = Property::factory()->create();
        $this->flows->receiveRent($this->property, 10_000_000, 0, '10.00', 'thue');

        $this->assertRefused(fn () => $this->flows->payOwner($other->owner, 1, 'x'), 'Tiền thuê của chủ nhà');
        $this->assertRefused(fn () => $this->ledger->post(Kind::OwnerPayout, $other->owner, [
            Line::debit(Account::OwnerRent, 1), Line::credit(Account::Bank, 1),
        ], 'y', $this->property), 'không thuộc chủ nhà');
    }

    public function test_reserve_fund_and_using_rent_as_advance(): void
    {
        $owner = $this->property->owner;
        $this->flows->receiveReserve($owner, 5_000_000, 'q1');
        $this->flows->spendReserve($this->property, 1_200_000, 'q2');
        $this->assertRefused(fn () => $this->flows->spendReserve($this->property, 3_800_001, 'q3'), 'Quỹ dự phòng');
        $this->flows->refundReserve($owner, 3_800_000, 'q4');

        $this->flows->receiveRent($this->property, 10_000_000, 0, '10.00', 'thue');
        $this->flows->advanceFromRent($this->property, 4_000_000, 'q5', $this->jobA);
        $this->assertBalances(['bank' => 10_000_000, 'owner_rent' => 5_000_000, 'owner_advance' => 4_000_000, 'fee_income' => 1_000_000]);
    }

    public function test_reversal_restores_balances_and_happens_once(): void
    {
        $rent = $this->flows->receiveRent($this->property, 12_000_000, 716_000, '10.00', 'thue');
        $reversal = $this->ledger->reverse($rent, 'Nhầm khách');

        $this->assertBalances([]);
        $this->assertSame($rent->id, $reversal->reversal_of);
        $this->assertTrue($reversal->is($this->ledger->reverse($rent, 'Bấm lại')));
        $this->assertSame(2, LedgerTransaction::count());
        $this->assertRefused(fn () => $this->ledger->reverse($reversal, 'x'), 'Không đảo một bút toán đảo');
        $this->assertRefused(fn () => $this->ledger->reverse($rent, ' '), 'lý do');
    }

    public function test_receipt_already_paid_out_cannot_be_reversed(): void
    {
        $rent = $this->flows->receiveRent($this->property, 10_000_000, 0, '10.00', 'thue');
        $this->flows->payOwner($this->property->owner, 9_000_000, 'chuyen');

        $this->assertRefused(fn () => $this->ledger->reverse($rent, 'Nhầm'), 'thiếu 9.000.000 đ');
    }

    public function test_invalid_input_is_refused(): void
    {
        $owner = $this->property->owner;
        $this->assertRefused(fn () => $this->ledger->post(Kind::OwnerPayout, $owner, [Line::debit(Account::Bank, 5), Line::credit(Account::OwnerRent, 4)], 'k'), 'không bằng nhau');
        $this->assertRefused(fn () => $this->flows->receiveReserve($owner, 0, 'k'), 'lớn hơn 0');
        $this->assertRefused(fn () => $this->flows->receiveReserve($owner, -5, 'k'), 'âm');
        $this->assertRefused(fn () => $this->flows->receiveReserve($owner, 5, 'k', now()->addDays(2)), 'tương lai');

        auth()->forgetGuards();
        $this->assertRefused(fn () => $this->flows->receiveReserve($owner, 5, 'k'), 'đăng nhập');
    }

    public function test_history_cannot_be_changed(): void
    {
        $transaction = $this->flows->receiveReserve($this->property->owner, 5_000, 'k');

        foreach ([fn () => $transaction->update(['note' => 'x']), fn () => $transaction->delete(), fn () => $transaction->entries()->first()->update(['debit' => 1])] as $attempt) {
            try {
                $attempt();
                $this->fail('Sổ cái đã bị thay đổi.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        foreach (['ledger_transactions', 'ledger_entries'] as $table) {
            foreach ([fn () => DB::table($table)->update(['owner_id' => $this->property->owner_id]), fn () => DB::table($table)->delete()] as $attempt) {
                try {
                    $attempt();
                    $this->fail("{$table} đã bị thay đổi.");
                } catch (QueryException $e) {
                    $this->assertStringContainsString('append-only', $e->getMessage());
                }
            }
        }
    }

    public function test_check_command_detects_an_unbalanced_transaction(): void
    {
        $transaction = $this->flows->receiveReserve($this->property->owner, 5_000, 'k');
        DB::table('ledger_entries')->insert(['transaction_id' => $transaction->id, 'account' => 'bank', 'owner_id' => $this->property->owner_id, 'debit' => 1, 'credit' => 0]);

        $this->artisan('app:kiem-tra-so-cai')->expectsOutputToContain("Giao dịch không cân: {$transaction->id}")->assertFailed();
    }

    public function test_check_command_detects_a_negative_balance(): void
    {
        $this->flows->receiveAdvance($this->property, 5_000_000, 'a', $this->jobA);
        $transaction = $this->flows->receiveAdvance($this->property, 1_000, 'b', $this->jobB);
        DB::table('ledger_entries')->insert([
            ['transaction_id' => $transaction->id, 'account' => 'owner_advance', 'owner_id' => $this->property->owner_id, 'property_id' => $this->property->id, 'debit' => 3_000, 'credit' => 0],
            ['transaction_id' => $transaction->id, 'account' => 'bank', 'owner_id' => $this->property->owner_id, 'property_id' => $this->property->id, 'debit' => 0, 'credit' => 3_000],
        ]);

        $this->artisan('app:kiem-tra-so-cai')->expectsOutputToContain('bị âm 2.000 đ')->assertFailed();
    }

    /** @return list<array{int, string, int}> */
    public static function percents(): array
    {
        return [
            [12_000_000, '10.00', 1_200_000], [12_345_678, '7.50', 925_926], [1, '50.00', 1], [1, '49.99', 0],
            [333, '33.33', 111], [10_000_000, '0.00', 0], [10_000_000, '100.00', 10_000_000], [20_000, '0.05', 10], [1_000, '5', 50],
        ];
    }

    #[DataProvider('percents')]
    public function test_percent_uses_exact_whole_dong(int $amount, string $percent, int $expected): void
    {
        $this->assertSame($expected, Percent::of($amount, $percent));
    }

    public function test_percent_over_100_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Percent::of(100, '100.01');
    }

    public function test_zero_rates_record_no_fee(): void
    {
        $this->flows->receiveRent($this->property, 10_000_000, 0, '0.00', 'thue');
        $this->assertNull($this->flows->chargeRepairFee($this->property, 5_000_000, '0.00', 'phi', $this->jobA));
        $this->assertBalances(['bank' => 10_000_000, 'owner_rent' => 10_000_000]);
    }

    public function test_only_director_and_accountant_see_the_ledger(): void
    {
        foreach ([[Role::GiamDoc, 200], [Role::KeToan, 200], [Role::VanHanh, 403]] as [$role, $status]) {
            $this->flushSession();
            $this->actingAs(User::factory()->role($role)->create());
            $this->get('/quan-tri/so-cai')->assertStatus($status);
        }
    }

    public function test_ledger_screen_shows_entries(): void
    {
        $this->seed(LedgerDemoSeeder::class);
        $transaction = LedgerTransaction::where('kind', Kind::RentReceived)->sole();

        Livewire::test(ListLedgerTransactions::class)
            ->assertCanSeeTableRecords(LedgerTransaction::all())
            ->mountTableAction('view', $transaction)
            ->assertMountedActionModalSee(['Tiền thuê của chủ nhà', '12.716.000 đ', '1.200.000 đ']);
    }
}
