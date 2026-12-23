<?php

namespace App\Billing;

use App\Enums\CommissionKind;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\LedgerAccount;
use App\Enums\PropertyStatus;
use App\Enums\UnitStatus;
use App\Exceptions\BusinessException;
use App\Ledger\Ledger;
use App\Ledger\MoneyFlows;
use App\Models\Lease;
use App\Models\LedgerTransaction;
use App\Models\Unit;
use App\Services\RateResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class LeaseService
{
    public function __construct(
        private RateResolver $rates,
        private MoneyFlows $flows,
        private Ledger $ledger,
        private InvoiceService $invoices,
    ) {}

    /** @param array<string, mixed> $data gồm các cột của leases và rent_steps */
    public function create(array $data): Lease
    {
        return DB::transaction(function () use ($data): Lease {
            // Khóa phòng để hai người không cùng lập hợp đồng chồng ngày.
            $unit = Unit::whereKey($data['unit_id'])->lockForUpdate()->firstOrFail();
            $unit->loadMissing('property');
            $steps = $data['rent_steps'] ?? [];
            unset($data['rent_steps']);

            $start = CarbonImmutable::parse($data['start_date'])->startOfDay();
            $end = CarbonImmutable::parse($data['end_date'])->startOfDay();
            $billingFrom = CarbonImmutable::parse($data['billing_from'] ?? $start)->startOfDay();

            if ($end->lt($start->addMonthNoOverflow()->subDay())) {
                throw new BusinessException('Hợp đồng phải từ một tháng trở lên. Hệ thống chưa hỗ trợ cho thuê theo ngày.');
            }

            if ($billingFrom->lt($start) || $billingFrom->gt($end)) {
                throw new BusinessException('Ngày bắt đầu thu tiền phải nằm trong thời hạn hợp đồng.');
            }

            if ($unit->status === UnitStatus::Ngung || $unit->property->status === PropertyStatus::Ngung) {
                throw new BusinessException('Phòng hoặc tài sản này đã ngừng sử dụng.');
            }

            $clash = $unit->leases()->overlapping($start, $end)->with('tenant')->lockForUpdate()->first();

            if ($clash) {
                throw new BusinessException("Trùng ngày với hợp đồng {$clash->code()} của {$clash->tenant->name} ({$clash->start_date->format('d/m/Y')} đến {$clash->lastDay()->format('d/m/Y')}).");
            }

            $dates = [];

            foreach ($steps as $step) {
                $from = CarbonImmutable::parse($step['from_date'])->startOfDay();

                if ($from->lte($start) || $from->gt($end) || isset($dates[$from->toDateString()])) {
                    throw new BusinessException('Mốc tăng giá phải nằm sau ngày bắt đầu, trong thời hạn hợp đồng và không trùng nhau.');
                }

                $dates[$from->toDateString()] = (int) $step['rent'];
            }

            $lease = Lease::create([
                ...$data,
                'start_date' => $start,
                'end_date' => $end,
                'billing_from' => $billingFrom,
                'rental_percent' => $this->rates->get($unit->property, CommissionKind::ChoThue),
                'status' => LeaseStatus::HieuLuc,
                'created_by' => auth()->id(),
            ]);

            foreach ($dates as $from => $rent) {
                $lease->rentSteps()->create(['from_date' => $from, 'rent' => $rent]);
            }

            $unit->syncStatus();

            return $lease;
        });
    }

    /** Khách trả nhà trước hạn. $lastDay là ngày ở cuối cùng. */
    public function end(Lease $lease, CarbonImmutable $lastDay): Lease
    {
        return DB::transaction(function () use ($lease, $lastDay): Lease {
            $lease = $this->lockActive($lease);
            $lastDay = $lastDay->startOfDay();

            if ($lastDay->lt($lease->start_date) || $lastDay->gte($lease->lastDay())) {
                throw new BusinessException('Ngày ở cuối phải từ ngày bắt đầu và trước ngày hết hạn hợp đồng.');
            }

            $lease->update([
                'ended_on' => $lastDay,
                'status' => $lastDay->lt(today()) ? LeaseStatus::KetThuc : LeaseStatus::HieuLuc,
            ]);
            $this->invoices->adjustForEarlyEnd($lease->load('rentSteps'));
            $lease->unit->syncStatus();

            return $lease;
        });
    }

    /** Chỉ dành cho hợp đồng nhập sai, chưa phát sinh tiền. */
    public function cancel(Lease $lease): Lease
    {
        return DB::transaction(function () use ($lease): Lease {
            $lease = $this->lockActive($lease);

            if ($lease->invoices()->where('paid', '>', 0)->exists() || $this->depositHeld($lease) > 0) {
                throw new BusinessException('Hợp đồng đã có tiền thu hoặc tiền cọc nên không hủy được. Hãy dùng "Kết thúc sớm".');
            }

            $lease->invoices()->get()->each->update(['status' => InvoiceStatus::Huy]);
            $lease->update(['status' => LeaseStatus::Huy]);
            $lease->unit->syncStatus();

            return $lease;
        });
    }

    public function depositHeld(Lease $lease): int
    {
        return $this->ledger->balance(LedgerAccount::Deposit, source: $lease);
    }

    public function receiveDeposit(Lease $lease, int $amount, CarbonImmutable $at, string $bankRef, string $key): LedgerTransaction
    {
        return DB::transaction(function () use ($lease, $amount, $at, $bankRef, $key): LedgerTransaction {
            $lease = Lease::whereKey($lease->id)->lockForUpdate()->firstOrFail();

            if ($done = LedgerTransaction::where('idempotency_key', "deposit:{$key}")->lockForUpdate()->first()) {
                return $done;
            }

            if ($lease->status !== LeaseStatus::HieuLuc) {
                throw new BusinessException('Hợp đồng không còn hiệu lực.');
            }

            if ($amount > $lease->deposit - $this->depositHeld($lease)) {
                throw new BusinessException('Số tiền vượt quá phần cọc còn phải thu.');
            }

            return $this->flows->receiveDeposit($lease->unit->property, $amount, "deposit:{$key}", $lease, $at, $bankRef);
        });
    }

    public function refundDeposit(Lease $lease, int $amount, CarbonImmutable $at, string $bankRef, string $key): LedgerTransaction
    {
        return $this->flows->refundDeposit($lease->unit->property, $amount, "deposit-refund:{$key}", $lease, $at, $bankRef);
    }

    /** Chạy hằng ngày: đóng hợp đồng đã qua ngày cuối và cập nhật phòng trống. */
    public function closeExpired(): int
    {
        $leases = Lease::where('status', LeaseStatus::HieuLuc)
            ->whereRaw('COALESCE(ended_on, end_date) < ?', [today()->toDateString()])->get();

        $leases->each(fn (Lease $lease) => $lease->update(['status' => LeaseStatus::KetThuc]));

        Unit::where('status', UnitStatus::DangThue)
            ->orWhereHas('leases', fn ($query) => $query->occupiedOn(today()))
            ->get()->each->syncStatus();

        return $leases->count();
    }

    private function lockActive(Lease $lease): Lease
    {
        $lease = Lease::whereKey($lease->id)->lockForUpdate()->firstOrFail();

        return $lease->status === LeaseStatus::HieuLuc
            ? $lease
            : throw new BusinessException('Hợp đồng không còn hiệu lực.');
    }
}
