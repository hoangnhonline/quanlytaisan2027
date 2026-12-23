<?php

namespace App\Billing;

use App\Enums\InvoiceLineKind;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\MeterKind;
use App\Exceptions\BusinessException;
use App\Ledger\Ledger;
use App\Ledger\MoneyFlows;
use App\Ledger\Percent;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MeterReading;
use App\Models\MoneyOrder;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(private MoneyFlows $flows, private Ledger $ledger) {}

    /** Lập hóa đơn cho mọi kỳ đã bắt đầu mà chưa có. Chạy lại nhiều lần không tạo trùng. */
    public function generateDue(?CarbonImmutable $until = null): int
    {
        $until ??= CarbonImmutable::today();

        // Gồm cả hợp đồng vừa hết hạn, để kỳ cuối không bị sót nếu có ngày tác vụ không chạy.
        return Lease::where('status', '!=', LeaseStatus::Huy)
            ->whereDate('billing_from', '<=', $until)
            ->pluck('id')
            ->sum(fn (int $id): int => $this->generateForLease($id, $until));
    }

    private function generateForLease(int $leaseId, CarbonImmutable $until): int
    {
        return DB::transaction(function () use ($leaseId, $until): int {
            $lease = Lease::whereKey($leaseId)->lockForUpdate()->firstOrFail();

            if ($lease->status === LeaseStatus::Huy) {
                return 0;
            }

            $lease->load('rentSteps');
            $existing = $lease->invoices()->lockForUpdate()->pluck('period_start')
                ->map(fn ($date) => CarbonImmutable::parse($date)->toDateString())->flip();
            $created = 0;

            for ($i = 0; ($period = Period::nth($lease, $i)) && $period->start->lte($until); $i++) {
                if ($period->start->lt($lease->billing_from) || $existing->has($period->start->toDateString())) {
                    continue;
                }

                $rent = $period->rent($lease->rentOn($period->start));
                $invoice = $lease->invoices()->create([
                    'period_start' => $period->start,
                    'period_end' => $period->end,
                    'due_date' => $period->dueDate($lease->due_day),
                    'total' => $rent,
                    'status' => $lease->meters() === [] ? InvoiceStatus::ChoThu : InvoiceStatus::ChoChiSo,
                ]);
                $invoice->lines()->create(['kind' => InvoiceLineKind::Thue, 'quantity' => 1, 'unit_price' => $rent, 'amount' => $rent]);
                $created++;
            }

            return $created;
        });
    }

    /** Chỉ số cũ của từng đồng hồ: lấy từ hóa đơn kỳ trước, kỳ đầu lấy chỉ số lúc giao nhà. */
    public function previousReading(Invoice $invoice, MeterKind $kind): int
    {
        return MeterReading::where('kind', $kind)
            ->join('invoices', 'invoices.id', '=', 'meter_readings.invoice_id')
            ->where('invoices.lease_id', $invoice->lease_id)
            ->where('invoices.status', '!=', InvoiceStatus::Huy)
            ->whereDate('invoices.period_start', '<', $invoice->period_start)
            ->orderByDesc('invoices.period_start')
            ->value('meter_readings.new_value') ?? $invoice->lease->meterStart($kind);
    }

    /**
     * Nhập hoặc sửa chỉ số khi hóa đơn chưa thu đồng nào.
     *
     * @param  array<string, int>  $values  theo giá trị của MeterKind
     */
    public function enterReadings(Invoice $invoice, array $values): Invoice
    {
        return DB::transaction(function () use ($invoice, $values): Invoice {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $lease = $invoice->lease;

            if ($invoice->paid > 0 || $invoice->status === InvoiceStatus::Huy) {
                throw new BusinessException('Hóa đơn đã thu tiền hoặc đã hủy nên không sửa chỉ số được.');
            }

            $others = $lease->invoices()->where('status', '!=', InvoiceStatus::Huy);

            if ((clone $others)->whereDate('period_start', '<', $invoice->period_start)->where('status', InvoiceStatus::ChoChiSo)->exists()) {
                throw new BusinessException('Hãy nhập chỉ số của kỳ trước rồi mới nhập kỳ này.');
            }

            if ((clone $others)->whereDate('period_start', '>', $invoice->period_start)->whereHas('readings')->exists()) {
                throw new BusinessException('Kỳ sau đã nhập chỉ số nên không sửa kỳ này được.');
            }

            foreach ($lease->meters() as $kind) {
                $old = $this->previousReading($invoice, $kind);
                $new = $values[$kind->value] ?? throw new BusinessException("Thiếu chỉ số {$kind->getLabel()}.");

                if ($new < $old) {
                    throw new BusinessException("Chỉ số {$kind->getLabel()} mới không được nhỏ hơn chỉ số cũ ({$old}).");
                }

                $invoice->readings()->updateOrCreate(['kind' => $kind], ['unit_id' => $lease->unit_id, 'old_value' => $old, 'new_value' => $new]);
                $price = $lease->meterPrice($kind);
                $invoice->lines()->updateOrCreate(
                    ['kind' => InvoiceLineKind::from($kind->value)],
                    ['quantity' => $new - $old, 'unit_price' => $price, 'amount' => ($new - $old) * $price],
                );
            }

            $invoice->update(['total' => (int) $invoice->lines()->sum('amount'), 'status' => InvoiceStatus::ChoThu]);

            return $invoice;
        });
    }

    /**
     * Ghi nhận khách trả tiền. Trả thiếu thì trừ điện nước trước (tiền phải nộp cho nhà cung cấp), rồi đến tiền thuê.
     * Hoa hồng chỉ tính trên phần tiền thuê đã thực thu.
     *
     * @param  bool  $fromDeposit  lấy từ tiền cọc đang giữ; chỉ MoneyOrderService gọi, sau khi giám đốc duyệt
     */
    public function recordPayment(Invoice $invoice, int $amount, CarbonImmutable $paidAt, string $bankRef, string $key, bool $fromDeposit = false): Payment
    {
        return DB::transaction(function () use ($invoice, $amount, $paidAt, $bankRef, $key, $fromDeposit): Payment {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $bankRef = trim($bankRef);

            // Bấm hai lần trên cùng một form.
            if ($done = Payment::where('idempotency_key', $key)->lockForUpdate()->first()) {
                return $done;
            }

            if (! in_array($invoice->status, [InvoiceStatus::ChoThu, InvoiceStatus::ThuMotPhan], true)) {
                throw new BusinessException("Hóa đơn đang ở trạng thái \"{$invoice->status->getLabel()}\" nên chưa thu được.");
            }

            if ($amount <= 0 || $amount > $invoice->remaining()) {
                throw new BusinessException('Số tiền phải lớn hơn 0 và không quá '.number_format($invoice->remaining(), 0, ',', '.').' đ còn phải thu.');
            }

            if ($bankRef === '') {
                throw new BusinessException('Cần nhập mã giao dịch ngân hàng.');
            }

            if ($used = Payment::where('active_bank_ref', $bankRef)->with('invoice')->lockForUpdate()->first()) {
                throw new BusinessException("Mã giao dịch ngân hàng này đã ghi cho hóa đơn {$used->invoice->code()}.");
            }

            $active = $invoice->payments()->active()->lockForUpdate()->get();
            $utilityTotal = (int) $invoice->lines()->where('kind', '!=', InvoiceLineKind::Thue)->sum('amount');
            $utility = min($amount, $utilityTotal - $active->sum('utility_amount'));
            $rent = $amount - $utility;
            $percent = $invoice->lease->rental_percent;
            $fee = max(0, Percent::of($active->sum('rent_amount') + $rent, $percent) - $active->sum('fee_amount'));

            $property = $invoice->lease->unit->property;
            $transaction = $fromDeposit
                ? $this->flows->depositToDebt($property, $rent, $utility, $fee, "payment:{$key}", $invoice->lease, $paidAt)
                : $this->flows->receiveRent($property, $rent, $utility, $percent, "payment:{$key}", $invoice, $paidAt, $bankRef, $fee);
            $payment = $invoice->payments()->create([
                'idempotency_key' => $key,
                'amount' => $amount,
                'rent_amount' => $rent,
                'utility_amount' => $utility,
                'fee_amount' => $fee,
                'paid_at' => $paidAt,
                'bank_ref' => $bankRef,
                'active_bank_ref' => $bankRef,
                'ledger_transaction_id' => $transaction->id,
                'created_by' => auth()->id(),
            ]);
            $this->refreshPaid($invoice);

            return $payment;
        });
    }

    /** Ghi nhầm thì đảo: sổ cái có bút toán ngược, hóa đơn trở lại còn nợ. */
    public function reversePayment(Payment $payment, string $reason, bool $fromDeposit = false): Payment
    {
        return DB::transaction(function () use ($payment, $reason, $fromDeposit): Payment {
            if (! $fromDeposit && MoneyOrder::where('payment_id', $payment->id)->exists()) {
                throw new BusinessException('Khoản này trừ từ tiền cọc. Giám đốc đảo ở mục "Duyệt chi".');
            }

            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->reversed_at) {
                return $payment;
            }

            $this->ledger->reverse($payment->ledgerTransaction, $reason);
            $payment->update(['reversed_at' => now(), 'reverse_reason' => $reason, 'active_bank_ref' => null]);
            $this->refreshPaid($invoice);

            return $payment;
        });
    }

    /** Kết thúc sớm: hủy kỳ chưa đến, tính lại kỳ cuối theo số ngày ở. Hóa đơn đã thu tiền thì không tự sửa. */
    public function adjustForEarlyEnd(Lease $lease): void
    {
        $periods = [];

        for ($i = 0; $period = Period::nth($lease, $i); $i++) {
            $periods[$period->start->toDateString()] = $period;
        }

        foreach ($lease->invoices()->where('status', '!=', InvoiceStatus::Huy)->whereDate('period_end', '>', $lease->lastDay())->lockForUpdate()->get() as $invoice) {
            $period = $periods[$invoice->period_start->toDateString()] ?? null;

            if ($invoice->paid > 0) {
                // Khách đã trả trọn kỳ rồi dọn đi giữa kỳ: giữ nguyên, không tự hoàn tiền.
                if ($period) {
                    continue;
                }

                throw new BusinessException("Hóa đơn {$invoice->code()} của kỳ sau ngày này đã thu tiền. Hãy đảo khoản thu đó trước.");
            }

            if (! $period) {
                $invoice->update(['status' => InvoiceStatus::Huy]);

                continue;
            }

            $rent = $period->rent($lease->rentOn($period->start));
            $invoice->lines()->where('kind', InvoiceLineKind::Thue)->update(['unit_price' => $rent, 'amount' => $rent]);
            $invoice->update(['period_end' => $period->end, 'total' => (int) $invoice->lines()->sum('amount')]);
        }
    }

    private function refreshPaid(Invoice $invoice): void
    {
        $paid = (int) $invoice->payments()->active()->lockForUpdate()->sum('amount');

        $invoice->update([
            'paid' => $paid,
            'status' => match (true) {
                $paid === 0 => InvoiceStatus::ChoThu,
                $paid === $invoice->total => InvoiceStatus::DaThu,
                default => InvoiceStatus::ThuMotPhan,
            },
        ]);
    }
}
