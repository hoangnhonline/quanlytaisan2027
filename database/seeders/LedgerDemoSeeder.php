<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Ledger\MoneyFlows;
use App\Models\Owner;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Dữ liệu ví dụ để xem thử sổ cái, đúng các số trong tài liệu thiết kế. Sổ cái không xóa được, nên chỉ chạy trên máy test. */
class LedgerDemoSeeder extends Seeder
{
    public function run(MoneyFlows $flows): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Không nạp dữ liệu ví dụ trên máy chủ thật.');
        }

        Auth::setUser(User::where('role', Role::GiamDoc)->where('is_active', true)->firstOrFail());

        DB::transaction(function () use ($flows): void {
            $owner = Owner::create(['name' => 'Chủ nhà ví dụ '.now()->format('His'), 'residence' => 'Hà Nội']);
            $property = Property::create([
                'owner_id' => $owner->id, 'type' => 'nha', 'name' => 'Nhà ví dụ', 'address' => 'Dương Đông',
                'area_m2' => 100, 'desired_term_months' => 36,
            ]);
            $property->createUnits();
            $unit = $property->units()->sole();
            $key = fn (string $name): string => "demo:{$owner->id}:{$name}";

            $flows->receiveDeposit($property, 12_000_000, $key('coc'), $unit);
            $flows->receiveRent($property, 12_000_000, 716_000, '10.00', $key('thue'));
            $flows->payOwner($owner, 10_800_000, $key('chuyen'));
            $flows->receiveAdvance($property, 86_100_000, $key('ung'), $unit);
            $flows->payContractor($property, 80_000_000, $key('thau'), $unit);
            $flows->chargeRepairFee($property, 80_000_000, '5.00', $key('phi'), $unit);
            $flows->refundAdvance($property, 2_100_000, $key('hoan'), $unit);
        });
    }
}
