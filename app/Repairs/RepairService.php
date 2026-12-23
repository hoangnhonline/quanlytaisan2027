<?php

namespace App\Repairs;

use App\Enums\CommissionKind;
use App\Enums\DocumentKind;
use App\Enums\LedgerAccount;
use App\Enums\Permission;
use App\Enums\RepairDecision as Decision;
use App\Enums\RepairStatus as Status;
use App\Exceptions\BusinessException;
use App\Ledger\Ledger;
use App\Ledger\MoneyFlows;
use App\Ledger\Percent;
use App\Models\Lease;
use App\Models\LedgerTransaction;
use App\Models\Property;
use App\Models\RepairApproval;
use App\Models\RepairExpense;
use App\Models\RepairJob;
use App\Models\RepairOption;
use App\Services\RateResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Quy trình sửa chữa:
 * soạn → chủ nhà duyệt → chủ nhà ứng đủ tiền → thi công → nghiệm thu → hoàn hoặc giữ tiền dư.
 * Mức duyệt và thực chi tính theo tiền làm; phí quản lý cộng thêm theo tỷ lệ đã chốt lúc gửi.
 */
class RepairService
{
    public function __construct(
        private Ledger $ledger,
        private MoneyFlows $flows,
        private RateResolver $rates,
        private RepairNotifier $notify,
    ) {}

    // --- Soạn và gửi

    /** @param list<array{name: string, days: int, expected_rent: ?int, items: list<array{name: string, amount: int}>}> $options */
    public function create(array $data, array $options): RepairJob
    {
        return DB::transaction(function () use ($data, $options): RepairJob {
            $this->checkUnit($data);
            $job = RepairJob::create([...$data, 'status' => Status::Nhap, 'created_by' => auth()->id()]);
            $this->writeOptions($job, $options);

            return $job;
        });
    }

    public function update(RepairJob $job, array $data, array $options): RepairJob
    {
        return DB::transaction(function () use ($job, $data, $options): RepairJob {
            $job = $this->lock($job, Status::Nhap, Status::YeuCauChinh);
            $this->checkUnit($data);

            if ($job->submitted_at) {
                // Bản đã gửi được giữ nguyên để đối chiếu; chỉnh là sang bản mới.
                $data['version'] = $job->version + 1;
                $data['submitted_at'] = null;
            } else {
                foreach ($job->currentOptions as $option) {
                    $option->items()->delete();
                    $option->delete();
                }
            }

            $job->update([...$data, 'status' => Status::Nhap]);
            $this->writeOptions($job, $options);

            return $job;
        });
    }

    public function submit(RepairJob $job): RepairJob
    {
        return DB::transaction(function () use ($job): RepairJob {
            $job = $this->lock($job, Status::Nhap);

            if (! $job->currentOptions()->exists()) {
                throw new BusinessException('Cần ít nhất một phương án.');
            }

            $job->update([
                'status' => Status::ChoDuyet,
                'repair_percent' => $this->rates->get($job->property, CommissionKind::SuaChua),
                'current_rent' => $this->currentRent($job),
                'submitted_at' => now(),
            ]);
            $this->notify->owner($job, 'Có phương án sửa chữa cần duyệt');

            return $job;
        });
    }

    public function withdraw(RepairJob $job): RepairJob
    {
        return DB::transaction(function () use ($job): RepairJob {
            $job = $this->lock($job, Status::ChoDuyet);
            $job->update(['status' => Status::Nhap]);

            return $job;
        });
    }

    // --- Chủ nhà quyết định

    public function approve(RepairJob $job, int $optionId): RepairJob
    {
        return DB::transaction(function () use ($job, $optionId): RepairJob {
            $job = $this->lockForOwner($job, Status::ChoDuyet);
            $option = $job->currentOptions()->with('items')->find($optionId)
                ?? throw new BusinessException('Phương án đã thay đổi. Hãy tải lại trang để xem bản mới nhất.');

            $job->update([
                'status' => Status::ChoUng,
                'approved_option_id' => $option->id,
                'approved_amount' => $option->cost(),
                'approved_at' => now(),
            ]);
            $this->record($job, Decision::Duyet, $job->withFee($option->cost()), option: $option);
            $this->notify->staff($job, 'Chủ nhà đã duyệt phương án sửa chữa');
            $this->refreshFunding($job);

            return $job;
        });
    }

    public function requestChange(RepairJob $job, string $note): RepairJob
    {
        return DB::transaction(function () use ($job, $note): RepairJob {
            $job = $this->lockForOwner($job, Status::ChoDuyet);
            $job->update(['status' => Status::YeuCauChinh]);
            $this->record($job, Decision::YeuCauChinh, note: $note);
            $this->notify->staff($job, 'Chủ nhà yêu cầu chỉnh phương án');

            return $job;
        });
    }

    /** Dùng tiền thuê hoặc quỹ dự phòng công ty đang giữ để ứng. Mỗi lần một lần đồng ý. */
    public function fundFrom(RepairJob $job, LedgerAccount $account, int $amount, string $key): RepairJob
    {
        return DB::transaction(function () use ($job, $account, $amount, $key): RepairJob {
            if ($this->alreadyPosted("repair-fund:{$key}")) {
                return $job->refresh();
            }

            $job = $this->lockForOwner($job, Status::ChoUng);
            $this->checkAdvance($job, $amount);

            [$method, $decision] = match ($account) {
                LedgerAccount::OwnerRent => ['advanceFromRent', Decision::DungTienThue],
                LedgerAccount::OwnerReserve => ['advanceFromReserve', Decision::DungQuy],
                default => throw new BusinessException('Không dùng được nguồn tiền này.'),
            };
            $this->flows->{$method}($job->property, $amount, "repair-fund:{$key}", $job);
            $this->record($job, $decision, $amount);
            $this->notify->staff($job, 'Chủ nhà đã ứng tiền sửa chữa', Permission::RecordMoney);
            $this->refreshFunding($job);

            return $job;
        });
    }

    public function decideExtra(RepairJob $job, bool $approve): RepairJob
    {
        return DB::transaction(function () use ($job, $approve): RepairJob {
            $job = $this->lockForOwner($job, Status::ChoDuyetThem);
            $extra = $job->withFee($job->extra_amount) - $job->withFee($job->approved_amount);

            $job->update($approve
                ? ['status' => Status::ChoUng, 'approved_amount' => $job->extra_amount, 'extra_amount' => null]
                : ['status' => Status::ThiCong, 'extra_amount' => null]);
            $this->record($job, $approve ? Decision::DuyetThem : Decision::KhongDuyetThem, $extra, $job->extra_reason);
            $this->notify->staff($job, $approve ? 'Chủ nhà đã duyệt chi thêm' : 'Chủ nhà không duyệt chi thêm');
            $this->refreshFunding($job);

            return $job;
        });
    }

    public function keepSurplus(RepairJob $job): RepairJob
    {
        return DB::transaction(function () use ($job): RepairJob {
            $job = $this->lockForOwner($job, Status::HoanThanh, Status::Huy);
            $amount = $this->held($job) ?: throw new BusinessException('Không còn tiền dư.');
            $this->flows->keepAdvance($job->property, $amount, "repair-keep:{$job->id}:".$job->approvals()->count(), $job);
            $this->record($job, Decision::GiuTienDu, $amount);
            $this->notify->staff($job, 'Chủ nhà giữ tiền dư trong quỹ dự phòng', Permission::RecordMoney);

            return $job;
        });
    }

    // --- Thực hiện

    public function receiveAdvance(RepairJob $job, int $amount, CarbonImmutable $at, string $bankRef, string $key): RepairJob
    {
        return DB::transaction(function () use ($job, $amount, $at, $bankRef, $key): RepairJob {
            if ($this->alreadyPosted("repair-advance:{$key}")) {
                return $job->refresh();
            }

            $job = $this->lock($job, Status::ChoUng);
            $this->checkAdvance($job, $amount);
            $this->flows->receiveAdvance($job->property, $amount, "repair-advance:{$key}", $job, $at, $bankRef);
            $this->refreshFunding($job);
            $this->notify->owner($job, 'Công ty đã nhận tiền ứng sửa chữa');

            return $job;
        });
    }

    public function start(RepairJob $job): RepairJob
    {
        return DB::transaction(function () use ($job): RepairJob {
            $job = $this->lock($job, Status::SanSang);
            $job->update(['status' => Status::ThiCong, 'started_at' => now()]);
            $this->notify->owner($job, 'Bắt đầu thi công');

            return $job;
        });
    }

    /** @param array{path: string, original_name?: ?string} $receipt */
    public function addExpense(RepairJob $job, string $vendor, int $amount, CarbonImmutable $at, string $bankRef, array $receipt, string $key, ?string $note = null): RepairExpense
    {
        return DB::transaction(function () use ($job, $vendor, $amount, $at, $bankRef, $receipt, $key, $note): RepairExpense {
            $job = RepairJob::whereKey($job->id)->lockForUpdate()->firstOrFail();

            if ($done = RepairExpense::where('idempotency_key', $key)->lockForUpdate()->first()) {
                return $done;
            }

            $this->ensure($job, Status::ThiCong);

            if ($amount > $this->remainingBudget($job)) {
                throw new BusinessException('Vượt mức được chi. Còn được chi '.$this->money($this->remainingBudget($job))
                    .($job->is_emergency ? ' theo hạn mức và số dư quỹ dự phòng.' : '. Hãy bấm "Xin duyệt chi thêm" để chủ nhà duyệt trước.'));
            }

            $transaction = $job->is_emergency
                ? $this->flows->spendReserve($job->property, $amount, "repair-expense:{$key}", $job, $at, $bankRef)
                : $this->flows->payContractor($job->property, $amount, "repair-expense:{$key}", $job, $at, $bankRef);
            $expense = $job->expenses()->create([
                'idempotency_key' => $key, 'vendor' => $vendor, 'amount' => $amount, 'spent_at' => $at, 'bank_ref' => $bankRef,
                'note' => $note, 'ledger_transaction_id' => $transaction->id, 'created_by' => auth()->id(),
            ]);
            $expense->documents()->create([
                'kind' => DocumentKind::ChungTu, 'title' => "Chứng từ chi: {$vendor}", 'path' => $receipt['path'],
                'original_name' => $receipt['original_name'] ?? null, 'uploaded_by' => auth()->id(),
            ]);

            if ($job->is_emergency) {
                $this->notify->owner($job, 'Đã chi khẩn cấp '.$this->money($amount).' từ quỹ dự phòng');
            }

            return $expense;
        });
    }

    public function reverseExpense(RepairExpense $expense, string $reason): RepairExpense
    {
        return DB::transaction(function () use ($expense, $reason): RepairExpense {
            $this->lock($expense->job, Status::ThiCong, Status::ChoDuyetThem, Status::ChoUng);
            $expense = RepairExpense::whereKey($expense->id)->lockForUpdate()->firstOrFail();

            if (! $expense->reversed_at) {
                $this->ledger->reverse($expense->ledgerTransaction, $reason);
                $expense->update(['reversed_at' => now(), 'reverse_reason' => $reason]);
            }

            return $expense;
        });
    }

    /** @param int $newTotal tổng tiền làm mới, chưa gồm phí */
    public function requestExtra(RepairJob $job, int $newTotal, string $reason): RepairJob
    {
        return DB::transaction(function () use ($job, $newTotal, $reason): RepairJob {
            $job = $this->lock($job, Status::ThiCong);

            if ($job->is_emergency) {
                throw new BusinessException('Việc khẩn cấp chỉ chi trong hạn mức quỹ dự phòng. Phần làm thêm hãy lập phương án thường.');
            }

            if ($newTotal <= $job->approved_amount) {
                throw new BusinessException('Tổng mới phải lớn hơn mức đã duyệt '.$this->money($job->approved_amount).'.');
            }

            $job->update(['status' => Status::ChoDuyetThem, 'extra_amount' => $newTotal, 'extra_reason' => $reason]);
            $this->notify->owner($job, 'Công ty xin duyệt chi thêm');

            return $job;
        });
    }

    public function complete(RepairJob $job): RepairJob
    {
        return DB::transaction(function () use ($job): RepairJob {
            $job = $this->lock($job, Status::ThiCong);
            $actual = $this->spent($job) ?: throw new BusinessException('Chưa ghi khoản chi nào. Hãy ghi đủ chi phí kèm chứng từ rồi nghiệm thu.');

            $this->flows->chargeRepairFee(
                $job->property, $actual, $job->repair_percent, "repair-fee:{$job->id}", $job,
                from: $job->is_emergency ? LedgerAccount::OwnerReserve : LedgerAccount::OwnerAdvance,
            );
            $job->update([
                'status' => Status::HoanThanh, 'actual_cost' => $actual,
                'fee' => Percent::of($actual, $job->repair_percent), 'completed_at' => now(),
            ]);
            $this->notify->owner($job, 'Đã nghiệm thu sửa chữa');

            return $job;
        });
    }

    public function refundSurplus(RepairJob $job, CarbonImmutable $at, string $bankRef, string $key): RepairJob
    {
        return DB::transaction(function () use ($job, $at, $bankRef, $key): RepairJob {
            $job = $this->lock($job, Status::HoanThanh, Status::Huy);
            $amount = $this->held($job) ?: throw new BusinessException('Không còn tiền dư để hoàn.');
            $this->flows->refundAdvance($job->property, $amount, "repair-refund:{$key}", $job, $at, $bankRef);
            $this->notify->owner($job, 'Công ty đã hoàn '.$this->money($amount).' tiền ứng còn dư');

            return $job;
        });
    }

    public function cancel(RepairJob $job): RepairJob
    {
        return DB::transaction(function () use ($job): RepairJob {
            $job = $this->lock($job, Status::Nhap, Status::ChoDuyet, Status::YeuCauChinh, Status::ChoUng, Status::SanSang);

            if ($job->started_at) {
                throw new BusinessException('Đã thi công nên không hủy được. Hãy nghiệm thu theo số đã chi.');
            }

            $job->update(['status' => Status::Huy]);
            $this->notify->owner($job, 'Việc sửa chữa đã hủy');

            return $job;
        });
    }

    /** Sự cố khẩn cấp: làm ngay, chi từ quỹ dự phòng trong hạn mức chủ nhà đã đồng ý trước. */
    public function createEmergency(array $data): RepairJob
    {
        return DB::transaction(function () use ($data): RepairJob {
            $this->checkUnit($data);
            $property = Property::with('owner')->findOrFail($data['property_id']);

            if ($property->owner->reserve_limit <= 0) {
                throw new BusinessException('Chủ nhà chưa có hạn mức chi khẩn cấp. Hãy lập phương án thường để chủ nhà duyệt.');
            }

            if ($this->ledger->balance(LedgerAccount::OwnerReserve, $property->owner) <= 0) {
                throw new BusinessException('Quỹ dự phòng của chủ nhà đang trống. Hãy lập phương án thường để chủ nhà duyệt.');
            }

            $job = RepairJob::create([
                ...$data, 'is_emergency' => true, 'status' => Status::ThiCong, 'started_at' => now(), 'created_by' => auth()->id(),
                'repair_percent' => $this->rates->get($property, CommissionKind::SuaChua),
            ]);
            $this->notify->owner($job, 'Đang xử lý sự cố khẩn cấp');

            return $job;
        });
    }

    // --- Số liệu

    public function spent(RepairJob $job): int
    {
        return (int) $job->expenses()->active()->sum('amount');
    }

    /** Tiền ứng của việc này công ty đang giữ. */
    public function held(RepairJob $job): int
    {
        return $this->ledger->balance(LedgerAccount::OwnerAdvance, source: $job);
    }

    /** Còn phải ứng để đủ mức đã duyệt gồm phí. */
    public function missingAdvance(RepairJob $job): int
    {
        return $job->approved_amount > 0 && ! $job->is_emergency
            ? max(0, $job->withFee($job->approved_amount) - $this->held($job) - $this->spent($job))
            : 0;
    }

    /** Còn được chi bao nhiêu tiền làm, sau khi chừa phí quản lý. */
    public function remainingBudget(RepairJob $job): int
    {
        $spent = $this->spent($job);

        if (! $job->is_emergency) {
            return max(0, $job->approved_amount - $spent);
        }

        $owner = $job->property->owner;
        $ceiling = min($owner->reserve_limit, $this->ledger->balance(LedgerAccount::OwnerReserve, $owner) + $spent);

        return max(0, $this->worksWithin($ceiling, $job) - $spent);
    }

    /** Tháng hoàn vốn, tính trên phần tiền thuê tăng thêm sau hoa hồng. Null nếu không tính được. */
    public function paybackMonths(RepairJob $job, RepairOption $option): ?float
    {
        $rate = $this->rates->find($job->property, CommissionKind::ChoThue);
        $gain = ($option->expected_rent ?? 0) - $job->current_rent;

        if ($rate === null || $gain <= 0 || $job->repair_percent === null) {
            return null;
        }

        $net = $gain - Percent::of($gain, $rate);

        return $net > 0 ? round($job->withFee($option->cost()) / $net, 1) : null;
    }

    // --- Nội bộ

    /** Số tiền làm lớn nhất mà cộng phí vẫn không vượt trần. */
    private function worksWithin(int $ceiling, RepairJob $job): int
    {
        $works = (int) floor($ceiling / (1 + (float) $job->repair_percent / 100)) + 2;

        while ($works > 0 && $job->withFee($works) > $ceiling) {
            $works--;
        }

        return max(0, $works);
    }

    private function currentRent(RepairJob $job): int
    {
        return Lease::occupiedOn(today())
            ->whereHas('unit', fn ($query) => $query->where('property_id', $job->property_id)->when($job->unit_id, fn ($query) => $query->whereKey($job->unit_id)))
            ->with('rentSteps')->get()->sum(fn (Lease $lease) => $lease->rentOn(today()));
    }

    private function checkAdvance(RepairJob $job, int $amount): void
    {
        $missing = $this->missingAdvance($job);

        if ($amount <= 0 || $amount > $missing) {
            throw new BusinessException('Số tiền phải lớn hơn 0 và không quá '.$this->money($missing).' còn phải ứng.');
        }
    }

    private function refreshFunding(RepairJob $job): void
    {
        if ($job->status === Status::ChoUng && $this->missingAdvance($job) === 0) {
            $job->update(['status' => $job->started_at ? Status::ThiCong : Status::SanSang]);
        }
    }

    private function writeOptions(RepairJob $job, array $options): void
    {
        foreach (array_values($options) as $i => $data) {
            $items = $data['items'] ?? [];

            if ($items === []) {
                throw new BusinessException('Mỗi phương án cần ít nhất một hạng mục.');
            }

            $option = $job->options()->create([
                'version' => $job->version, 'position' => $i + 1, 'name' => $data['name'], 'days' => $data['days'],
                'expected_rent' => $data['expected_rent'] ?? null,
            ]);

            foreach ($items as $item) {
                $option->items()->create(['name' => $item['name'], 'amount' => $item['amount']]);
            }
        }
    }

    private function checkUnit(array $data): void
    {
        if (($data['unit_id'] ?? null) && ! Property::findOrFail($data['property_id'])->units()->whereKey($data['unit_id'])->exists()) {
            throw new BusinessException('Phòng không thuộc tài sản đã chọn.');
        }
    }

    private function record(RepairJob $job, Decision $decision, ?int $amount = null, ?string $note = null, ?RepairOption $option = null): RepairApproval
    {
        return $job->approvals()->create([
            'decision' => $decision, 'amount' => $amount, 'note' => $note, 'option_id' => $option?->id,
            'user_id' => auth()->id(), 'ip' => request()->ip(),
        ]);
    }

    private function lock(RepairJob $job, Status ...$allowed): RepairJob
    {
        $job = RepairJob::whereKey($job->id)->lockForUpdate()->firstOrFail();
        $this->ensure($job, ...$allowed);

        return $job;
    }

    private function lockForOwner(RepairJob $job, Status ...$allowed): RepairJob
    {
        Gate::authorize('decide', $job);

        return $this->lock($job, ...$allowed);
    }

    private function ensure(RepairJob $job, Status ...$allowed): void
    {
        if (! in_array($job->status, $allowed, true)) {
            throw new BusinessException("Việc này đang ở trạng thái \"{$job->status->getLabel()}\" nên không làm được thao tác này. Hãy tải lại trang.");
        }
    }

    /** Bấm hai lần trên cùng một form. */
    private function alreadyPosted(string $key): bool
    {
        return LedgerTransaction::where('idempotency_key', $key)->exists();
    }

    private function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').' đ';
    }
}
