<?php

namespace App\Settlement;

use App\Billing\InvoiceService;
use App\Billing\LeaseService;
use App\Enums\LedgerAccount;
use App\Enums\MoneyOrderKind as Kind;
use App\Enums\MoneyOrderStatus as Status;
use App\Enums\Permission;
use App\Enums\StatementStatus;
use App\Exceptions\BusinessException;
use App\Ledger\Ledger;
use App\Ledger\MoneyFlows;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\LedgerTransaction;
use App\Models\MoneyOrder;
use App\Models\Owner;
use App\Models\OwnerStatement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Các khoản cần hai người: kế toán lập, giám đốc duyệt.
 * Chuyển tiền chủ nhà và rút doanh thu còn một bước chuyển khoản sau khi duyệt; trừ cọc ghi sổ ngay khi duyệt.
 *
 * Thứ tự khóa: chủ nhà → sao kê → đề nghị, hoặc hợp đồng → đề nghị → hóa đơn → chủ nhà.
 */
class MoneyOrderService
{
    public function __construct(
        private Ledger $ledger,
        private MoneyFlows $flows,
        private InvoiceService $invoices,
        private LeaseService $leases,
        private SettlementNotifier $notify,
    ) {}

    // --- Kế toán lập

    /** Gửi duyệt sao kê kèm lệnh chuyển. Số tiền 0 nghĩa là chốt kỳ mà không chuyển, tiền để lại kỳ sau. */
    public function requestPayout(OwnerStatement $statement, int $amount, ?string $note = null): MoneyOrder
    {
        Gate::authorize(Permission::PreparePayouts);

        return DB::transaction(function () use ($statement, $amount, $note): MoneyOrder {
            $statement = $this->lockStatement($statement->id);

            if ($statement->status !== StatementStatus::Nhap) {
                throw new BusinessException('Sao kê này đã gửi duyệt hoặc đã chốt.');
            }

            $max = $this->payable($statement);

            if ($amount < 0 || $amount > $max) {
                throw new BusinessException('Chỉ chuyển được tối đa '.$this->money($max).'.');
            }

            $statement->update(['status' => StatementStatus::ChoDuyet]);

            return $this->create(Kind::ChuyenChuNha, $amount, $note, ['owner_id' => $statement->owner_id, 'statement_id' => $statement->id]);
        });
    }

    public function requestWithdrawal(int $amount, string $reason): MoneyOrder
    {
        Gate::authorize(Permission::PreparePayouts);

        return DB::transaction(function () use ($amount, $reason): MoneyOrder {
            Owner::orderBy('id')->lockForUpdate()->pluck('id');
            $this->ensureWithin($amount, $this->withdrawable());

            return $this->create(Kind::RutDoanhThu, $amount, $reason);
        });
    }

    /** Có hóa đơn thì trừ vào nợ của hóa đơn đó; không có thì là bồi thường hư hỏng cho chủ nhà. */
    public function requestDeduction(Lease $lease, int $amount, string $reason, ?Invoice $invoice = null): MoneyOrder
    {
        Gate::authorize(Permission::PreparePayouts);

        return DB::transaction(function () use ($lease, $amount, $reason, $invoice): MoneyOrder {
            $lease = Lease::whereKey($lease->id)->lockForUpdate()->firstOrFail();

            if ($invoice && $invoice->lease_id !== $lease->id) {
                throw new BusinessException('Hóa đơn không thuộc hợp đồng này.');
            }

            if (trim($reason) === '') {
                throw new BusinessException('Cần ghi lý do trừ cọc.');
            }

            $this->ensureWithin($amount, $this->deductible($lease));

            if ($invoice) {
                $pending = (int) MoneyOrder::open()->where('invoice_id', $invoice->id)->sum('amount');
                $this->ensureWithin($amount, $invoice->refresh()->remaining() - $pending);
            }

            return $this->create($invoice ? Kind::TruCocNo : Kind::TruCocHong, $amount, $reason, [
                'owner_id' => $lease->unit->property->owner_id, 'lease_id' => $lease->id, 'invoice_id' => $invoice?->id,
            ]);
        });
    }

    public function cancel(MoneyOrder $order): MoneyOrder
    {
        Gate::authorize(Permission::PreparePayouts);

        return DB::transaction(function () use ($order): MoneyOrder {
            $order = $this->lock($order, Status::ChoDuyet, Status::DaDuyet);

            // Đã duyệt thì sao kê đã chốt và chủ nhà đã xem; tiền chưa chuyển tự sang kỳ sau.
            if ($order->status === Status::ChoDuyet) {
                $order->statement?->update(['status' => StatementStatus::Nhap]);
            }

            $order->update(['status' => Status::Huy]);

            return $order;
        });
    }

    // --- Giám đốc quyết định

    public function approve(MoneyOrder $order): MoneyOrder
    {
        Gate::authorize(Permission::ApprovePayouts);

        return DB::transaction(function () use ($order): MoneyOrder {
            $order = $this->lock($order, Status::ChoDuyet);
            $this->decide($order, Status::DaDuyet);

            if ($order->statement) {
                $order->statement->update(['status' => StatementStatus::DaChot, 'closed_at' => now()]);
                $this->notify->owner($order->owner_id, "Có sao kê tháng {$order->statement->month()}", 'Bấm để xem thu chi và số tiền công ty chuyển.', $this->statementUrl($order));
            }

            if (! $order->kind->needsBankTransfer()) {
                $this->deduct($order);
            } elseif ($order->amount === 0) {
                $order->update(['status' => Status::DaXong]);
            } else {
                $this->notify->staff(Permission::PreparePayouts, 'Đã duyệt, chờ chuyển khoản', $order->auditLabel(), $this->url($order));
            }

            return $order;
        });
    }

    public function reject(MoneyOrder $order, string $note): MoneyOrder
    {
        Gate::authorize(Permission::ApprovePayouts);

        return DB::transaction(function () use ($order, $note): MoneyOrder {
            $order = $this->lock($order, Status::ChoDuyet);
            $this->decide($order, Status::TuChoi, $note);
            $order->statement?->update(['status' => StatementStatus::Nhap]);
            $this->notify->staff(Permission::PreparePayouts, 'Giám đốc không duyệt', $order->auditLabel().': '.$note, $this->url($order));

            return $order;
        });
    }

    // --- Chuyển khoản

    public function pay(MoneyOrder $order, CarbonImmutable $at, string $bankRef): MoneyOrder
    {
        Gate::authorize(Permission::RecordMoney);

        return DB::transaction(function () use ($order, $at, $bankRef): MoneyOrder {
            $order = $this->lock($order, Status::DaDuyet);
            $bankRef = trim($bankRef);

            if ($bankRef === '' || MoneyOrder::where('bank_ref', $bankRef)->exists()) {
                throw new BusinessException($bankRef === '' ? 'Cần nhập mã giao dịch ngân hàng.' : 'Mã giao dịch ngân hàng này đã dùng cho một đề nghị khác.');
            }

            if ($order->kind === Kind::ChuyenChuNha) {
                if ($this->ledger->balance(LedgerAccount::OwnerRent, $order->owner) < $order->amount) {
                    throw new BusinessException('Tiền thuê đang giữ không còn đủ, có thể chủ nhà vừa dùng để ứng sửa chữa. Hãy hủy đề nghị này; phần còn lại tự sang kỳ sau.');
                }

                $this->flows->payOwner($order->owner, $order->amount, $order->ledgerKey(), $order, $at, $bankRef);
                $this->notify->owner($order->owner_id, 'Công ty đã chuyển '.$this->money($order->amount), "Tiền thuê kỳ {$order->statement->month()}, mã giao dịch {$bankRef}.", $this->statementUrl($order));
            } else {
                $this->withdraw($order, $at, $bankRef);
            }

            $order->update(['status' => Status::DaXong, 'paid_at' => $at, 'bank_ref' => $bankRef]);

            return $order;
        });
    }

    /** Ngân hàng trả lại tiền hoặc ghi nhầm: đảo sổ. Khoản chuyển trở về chờ chuyển khoản, khoản trừ cọc thì kết thúc. */
    public function reverse(MoneyOrder $order, string $reason): MoneyOrder
    {
        Gate::authorize($order->kind->needsBankTransfer() ? Permission::RecordMoney : Permission::ApprovePayouts);

        return DB::transaction(function () use ($order, $reason): MoneyOrder {
            $order = $this->lock($order, Status::DaXong);

            if ($order->amount === 0) {
                throw new BusinessException('Đề nghị này không có tiền để đảo.');
            }

            if ($order->payment) {
                $this->invoices->reversePayment($order->payment, $reason, fromDeposit: true);
                $order->update(['status' => Status::DaDao]);

                return $order;
            }

            $key = $order->ledgerKey();
            LedgerTransaction::where('idempotency_key', $key)->orWhere('idempotency_key', 'like', "{$key}:%")->orderBy('owner_id')->get()
                ->each(fn (LedgerTransaction $transaction) => $this->ledger->reverse($transaction, $reason));

            $order->update($order->kind->needsBankTransfer()
                ? ['status' => Status::DaDuyet, 'attempt' => $order->attempt + 1, 'paid_at' => null, 'bank_ref' => null]
                : ['status' => Status::DaDao]);

            if ($order->statement) {
                $this->notify->owner($order->owner_id, 'Khoản chuyển tiền bị trả lại', "Kỳ {$order->statement->month()}: {$reason}. Công ty sẽ chuyển lại.", $this->statementUrl($order));
            }

            return $order;
        });
    }

    // --- Số liệu

    /** Không quá số dư cuối kỳ, không quá số còn giữ lúc này, và chừa lệnh chuyển kỳ trước đã duyệt mà chưa chuyển. */
    public function payable(OwnerStatement $statement): int
    {
        $waiting = (int) MoneyOrder::open()->where('kind', Kind::ChuyenChuNha)->where('owner_id', $statement->owner_id)->sum('amount');

        return max(0, min($statement->closing_balance, $this->ledger->balance(LedgerAccount::OwnerRent, $statement->owner)) - $waiting);
    }

    /** Hoa hồng còn rút được, đã trừ các đề nghị đang chờ. */
    public function withdrawable(): int
    {
        return max(0, $this->ledger->balance(LedgerAccount::FeeIncome) - (int) MoneyOrder::open()->where('kind', Kind::RutDoanhThu)->sum('amount'));
    }

    public function deductible(Lease $lease): int
    {
        return max(0, $this->leases->depositHeld($lease) - (int) MoneyOrder::open()->where('lease_id', $lease->id)->sum('amount'));
    }

    // --- Nội bộ

    private function deduct(MoneyOrder $order): void
    {
        $payment = null;

        if ($order->kind === Kind::TruCocNo) {
            $payment = $this->invoices->recordPayment($order->invoice, $order->amount, CarbonImmutable::now(), "TRU-COC-{$order->id}", $order->ledgerKey(), fromDeposit: true);
        } else {
            $this->flows->depositToOwner($order->lease->unit->property, $order->amount, $order->ledgerKey(), $order->lease);
        }

        $order->update(['status' => Status::DaXong, 'paid_at' => now(), 'payment_id' => $payment?->id]);
    }

    /** Hoa hồng ghi theo từng chủ nhà, nên chia số rút lần lượt theo hoa hồng còn lại của mỗi người. */
    private function withdraw(MoneyOrder $order, CarbonImmutable $at, string $bankRef): void
    {
        $left = $order->amount;

        if ($left > $this->ledger->balance(LedgerAccount::FeeIncome)) {
            throw new BusinessException('Hoa hồng còn lại không đủ, có thể vừa có khoản thu bị đảo. Hãy hủy đề nghị này rồi lập lại.');
        }

        foreach (Owner::orderBy('id')->get() as $owner) {
            $part = min($left, $this->ledger->balance(LedgerAccount::FeeIncome, $owner));

            if ($part > 0) {
                $this->flows->withdrawRevenue($owner, $part, "{$order->ledgerKey()}:{$owner->id}", $order, $at, $bankRef);
                $left -= $part;
            }
        }
    }

    private function create(Kind $kind, int $amount, ?string $reason, array $links = []): MoneyOrder
    {
        $order = MoneyOrder::create(['kind' => $kind, 'amount' => $amount, 'reason' => $reason, 'prepared_by' => auth()->id(), ...$links]);
        $this->notify->staff(Permission::ApprovePayouts, 'Có đề nghị chờ duyệt', $order->auditLabel(), $this->url($order));

        return $order;
    }

    private function decide(MoneyOrder $order, Status $status, ?string $note = null): void
    {
        if ($order->prepared_by === auth()->id()) {
            throw new BusinessException('Người lập đề nghị không tự duyệt được.');
        }

        $order->update(['status' => $status, 'decided_by' => auth()->id(), 'decided_at' => now(), 'decision_note' => $note]);
    }

    private function lockStatement(int $id): OwnerStatement
    {
        Owner::whereKey(OwnerStatement::whereKey($id)->value('owner_id'))->lockForUpdate()->firstOrFail();

        return OwnerStatement::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function lock(MoneyOrder $order, Status ...$allowed): MoneyOrder
    {
        match ($order->kind) {
            Kind::ChuyenChuNha => $this->lockStatement($order->statement_id),
            Kind::RutDoanhThu => Owner::orderBy('id')->lockForUpdate()->pluck('id'),
            Kind::TruCocNo, Kind::TruCocHong => Lease::whereKey($order->lease_id)->lockForUpdate()->firstOrFail(),
        };
        $order = MoneyOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

        return in_array($order->status, $allowed, true)
            ? $order
            : throw new BusinessException("Đề nghị đang ở trạng thái \"{$order->status->getLabel()}\" nên không làm được thao tác này. Hãy tải lại trang.");
    }

    private function ensureWithin(int $amount, int $max): void
    {
        if ($amount <= 0 || $amount > $max) {
            throw new BusinessException('Số tiền phải lớn hơn 0 và không quá '.$this->money(max(0, $max)).'.');
        }
    }

    private function url(MoneyOrder $order): string
    {
        return url("/quan-tri/duyet-chi/{$order->id}");
    }

    private function statementUrl(MoneyOrder $order): string
    {
        return url("/chu-nha/sao-ke/{$order->statement_id}");
    }

    private function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').' đ';
    }
}
