<?php

namespace Database\Seeders;

use App\Billing\InvoiceService;
use App\Billing\LeaseService;
use App\Enums\MeterKind;
use App\Enums\Role;
use App\Ledger\MoneyFlows;
use App\Models\CommissionRule;
use App\Models\Invoice;
use App\Models\Owner;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\User;
use App\Repairs\RepairService;
use App\Settlement\MoneyOrderService;
use App\Settlement\StatementService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Một chủ nhà ví dụ có đủ số liệu để xem thử cổng chủ nhà và đối soát. Sổ cái không xóa được, nên chỉ chạy trên máy test. */
class PortalDemoSeeder extends Seeder
{
    public function run(LeaseService $leases, InvoiceService $invoices, MoneyFlows $flows, RepairService $repairs, StatementService $statements, MoneyOrderService $orders): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Không nạp dữ liệu ví dụ trên máy chủ thật.');
        }

        $director = User::where('role', Role::GiamDoc)->where('is_active', true)->firstOrFail();
        $tag = now()->format('dmHis');
        $password = Str::password(12, symbols: false).'a1';

        DB::transaction(function () use ($leases, $invoices, $flows, $repairs, $statements, $orders, $director, $tag, $password): void {
            Auth::setUser($director);
            $lastMonth = CarbonImmutable::today()->startOfMonth()->subMonth();
            $key = fn (string $name): string => "demo-{$tag}-{$name}";

            $owner = Owner::create(['name' => 'Cô Nguyệt (ví dụ)', 'residence' => 'Hà Nội', 'bank_account' => 'Ngân hàng ví dụ, 0000000000', 'reserve_limit' => 5_000_000]);
            $ownerUser = User::create(['name' => $owner->name, 'email' => "chunha.{$tag}@example.com", 'role' => Role::ChuNha, 'owner_id' => $owner->id, 'password' => $password]);
            $accountant = User::create(['name' => 'Kế toán (ví dụ)', 'email' => "ketoan.{$tag}@example.com", 'role' => Role::KeToan, 'password' => $password]);

            foreach (['cho_thue' => 10, 'sua_chua' => 5, 'ban' => 2] as $kind => $percent) {
                CommissionRule::create(['owner_id' => $owner->id, 'kind' => $kind, 'percent' => $percent, 'effective_from' => $lastMonth, 'created_by' => $director->id]);
            }

            $house = Property::create(['owner_id' => $owner->id, 'type' => 'nha', 'name' => 'Nhà Trần Hưng Đạo', 'address' => 'Dương Đông', 'area_m2' => 120, 'desired_term_months' => 36]);
            $rooms = Property::create(['owner_id' => $owner->id, 'type' => 'nha_tro', 'name' => 'Nhà trọ Cửa Lấp', 'address' => 'Dương Tơ', 'area_m2' => 240, 'desired_term_months' => 60]);
            $house->createUnits();
            $rooms->createUnits(3);
            $flows->receiveReserve($owner, 10_000_000, $key('quy'), $lastMonth, $key('QUY'));

            foreach ([[$house->units()->sole(), 'Anh Tuấn', 18_000_000], [$rooms->units()->orderBy('id')->first(), 'Chị Oanh', 3_500_000]] as $i => [$unit, $name, $rent]) {
                $lease = $leases->create([
                    'unit_id' => $unit->id, 'tenant_id' => Tenant::create(['name' => "{$name} (ví dụ)"])->id, 'start_date' => $lastMonth, 'end_date' => $lastMonth->addYear()->subDay(),
                    'rent' => $rent, 'deposit' => $rent, 'due_day' => 5, 'electricity_price' => 3_500, 'electricity_start' => 1_000,
                ]);
                $leases->receiveDeposit($lease, $rent, $lastMonth, $key("COC{$i}"), $key("coc{$i}"));
                $invoices->generateDue();

                foreach ($lease->invoices()->orderBy('period_start')->get() as $n => $invoice) {
                    $invoices->enterReadings($invoice, [MeterKind::Dien->value => 1_000 + 150 * ($n + 1)]);

                    // Tháng này chị Oanh chưa trả, để thấy khoản còn nợ.
                    if ($n === 0 || $i === 0) {
                        $this->pay($invoices, $invoice, $key("THU{$i}{$n}"));
                    }
                }
            }

            $repairs->submit($repairs->create(['property_id' => $rooms->id, 'title' => 'Chống thấm mái', 'reason' => 'Mái thấm vào mùa mưa.'], [
                ['name' => 'Chống thấm toàn bộ', 'days' => 7, 'expected_rent' => null, 'items' => [['name' => 'Vật tư', 'amount' => 8_000_000], ['name' => 'Nhân công', 'amount' => 5_000_000]]],
            ]));

            Auth::setUser($accountant);
            $statement = $statements->build($owner, $lastMonth);
            $order = $orders->requestPayout($statement, $orders->payable($statement));
            Auth::setUser($director);
            $orders->approve($order);
            Auth::setUser($accountant);
            $orders->pay($order, CarbonImmutable::today(), $key('CHUYEN'));

            $this->command?->table(['Cổng', 'Email', 'Mật khẩu'], [
                ['/chu-nha', $ownerUser->email, $password],
                ['/quan-tri (kế toán)', $accountant->email, $password],
            ]);
        });
    }

    private function pay(InvoiceService $invoices, Invoice $invoice, string $key): void
    {
        $invoice->refresh();
        $invoices->recordPayment($invoice, $invoice->total, $invoice->period_start, $key, $key);
    }
}
