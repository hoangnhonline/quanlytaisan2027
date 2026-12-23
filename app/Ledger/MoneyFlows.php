<?php

namespace App\Ledger;

use App\Enums\LedgerAccount as Account;
use App\Enums\LedgerKind as Kind;
use App\Exceptions\LedgerException;
use App\Models\LedgerTransaction;
use App\Models\Owner;
use App\Models\Property;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Các nghiệp vụ tiền theo thiết kế giai đoạn 1.
 * $key là khóa chống ghi trùng, đặt theo chứng từ, ví dụ "payment:123".
 */
class MoneyFlows
{
    public function __construct(private Ledger $ledger) {}

    /** Khách trả một hóa đơn: tách tiền thuê, điện nước thu hộ và hoa hồng trên tiền thuê. */
    public function receiveRent(Property $property, int $rent, int $utilities, string $rentalPercent, string $key, ?Model $source = null, ?CarbonInterface $at = null, ?string $bankRef = null, ?int $fee = null): LedgerTransaction
    {
        // Trả nhiều lần thì bên gọi tính phí cộng dồn, để tổng phí không lệch do làm tròn.
        $fee ??= Percent::of($rent, $rentalPercent);

        return $this->ledger->post(Kind::RentReceived, $property->owner, $this->lines([
            ['debit', Account::Bank, $rent + $utilities],
            ['credit', Account::OwnerRent, $rent],
            ['credit', Account::Utility, $utilities],
            ['debit', Account::OwnerRent, $fee],
            ['credit', Account::FeeIncome, $fee],
        ]), $key, $property, $source, $at, $bankRef);
    }

    public function payUtilities(Property $property, int $amount, string $key, ?Model $source = null, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::UtilityPaid, Account::Utility, Account::Bank, $property->owner, $amount, $key, $property, $source, $at, $bankRef);
    }

    public function receiveDeposit(Property $property, int $amount, string $key, Model $lease, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::DepositReceived, Account::Bank, Account::Deposit, $property->owner, $amount, $key, $property, $lease, $at, $bankRef);
    }

    public function refundDeposit(Property $property, int $amount, string $key, Model $lease, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::DepositRefunded, Account::Deposit, Account::Bank, $property->owner, $amount, $key, $property, $lease, $at, $bankRef);
    }

    /** Trừ cọc trả hóa đơn: tách như khi khách trả tiền, chỉ khác là tiền lấy từ cọc. Chứng từ phải là hợp đồng vì cọc giữ theo hợp đồng. */
    public function depositToDebt(Property $property, int $rent, int $utilities, int $fee, string $key, Model $lease, ?CarbonInterface $at = null): LedgerTransaction
    {
        return $this->ledger->post(Kind::DepositToDebt, $property->owner, $this->lines([
            ['debit', Account::Deposit, $rent + $utilities],
            ['credit', Account::OwnerRent, $rent],
            ['credit', Account::Utility, $utilities],
            ['debit', Account::OwnerRent, $fee],
            ['credit', Account::FeeIncome, $fee],
        ]), $key, $property, $lease, $at);
    }

    /** Bồi thường hư hỏng thuộc về chủ nhà, công ty không tính hoa hồng. */
    public function depositToOwner(Property $property, int $amount, string $key, Model $lease, ?CarbonInterface $at = null): LedgerTransaction
    {
        return $this->move(Kind::DepositToOwner, Account::Deposit, Account::OwnerRent, $property->owner, $amount, $key, $property, $lease, $at);
    }

    public function receiveAdvance(Property $property, int $amount, string $key, Model $job, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::AdvanceReceived, Account::Bank, Account::OwnerAdvance, $property->owner, $amount, $key, $property, $job, $at, $bankRef);
    }

    /** Chỉ gọi sau khi chủ nhà đã bấm đồng ý cho đúng lần này. */
    public function advanceFromRent(Property $property, int $amount, string $key, Model $job, ?CarbonInterface $at = null): LedgerTransaction
    {
        return $this->move(Kind::AdvanceFromRent, Account::OwnerRent, Account::OwnerAdvance, $property->owner, $amount, $key, $property, $job, $at);
    }

    /** Chỉ gọi sau khi chủ nhà đã bấm đồng ý cho đúng lần này. */
    public function advanceFromReserve(Property $property, int $amount, string $key, Model $job, ?CarbonInterface $at = null): LedgerTransaction
    {
        return $this->move(Kind::AdvanceFromReserve, Account::OwnerReserve, Account::OwnerAdvance, $property->owner, $amount, $key, $property, $job, $at);
    }

    /** Chủ nhà chọn giữ tiền dư cho lần sau. */
    public function keepAdvance(Property $property, int $amount, string $key, Model $job, ?CarbonInterface $at = null): LedgerTransaction
    {
        return $this->move(Kind::AdvanceKept, Account::OwnerAdvance, Account::OwnerReserve, $property->owner, $amount, $key, $property, $job, $at);
    }

    public function payContractor(Property $property, int $amount, string $key, Model $job, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::ContractorPaid, Account::OwnerAdvance, Account::Bank, $property->owner, $amount, $key, $property, $job, $at, $bankRef);
    }

    /** Phí tính trên thực chi đã nghiệm thu. Tỷ lệ 0% thì không ghi gì. */
    public function chargeRepairFee(Property $property, int $actualCost, string $repairPercent, string $key, Model $job, ?CarbonInterface $at = null, Account $from = Account::OwnerAdvance): ?LedgerTransaction
    {
        $fee = Percent::of($actualCost, $repairPercent);

        return $fee === 0 ? null : $this->move(Kind::RepairFee, $from, Account::FeeIncome, $property->owner, $fee, $key, $property, $job, $at);
    }

    public function refundAdvance(Property $property, int $amount, string $key, Model $job, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::AdvanceRefunded, Account::OwnerAdvance, Account::Bank, $property->owner, $amount, $key, $property, $job, $at, $bankRef);
    }

    public function receiveReserve(Owner $owner, int $amount, string $key, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::ReserveReceived, Account::Bank, Account::OwnerReserve, $owner, $amount, $key, at: $at, bankRef: $bankRef);
    }

    public function spendReserve(Property $property, int $amount, string $key, ?Model $job = null, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::ReserveSpent, Account::OwnerReserve, Account::Bank, $property->owner, $amount, $key, $property, $job, $at, $bankRef);
    }

    public function refundReserve(Owner $owner, int $amount, string $key, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::ReserveRefunded, Account::OwnerReserve, Account::Bank, $owner, $amount, $key, at: $at, bankRef: $bankRef);
    }

    public function payOwner(Owner $owner, int $amount, string $key, ?Model $order = null, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::OwnerPayout, Account::OwnerRent, Account::Bank, $owner, $amount, $key, null, $order, $at, $bankRef);
    }

    /** Hoa hồng ghi theo từng chủ nhà, nên rút cũng ghi theo từng chủ nhà. */
    public function withdrawRevenue(Owner $owner, int $amount, string $key, Model $order, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->move(Kind::RevenueWithdrawn, Account::FeeIncome, Account::Bank, $owner, $amount, $key, null, $order, $at, $bankRef);
    }

    private function move(Kind $kind, Account $debit, Account $credit, Owner $owner, int $amount, string $key, ?Property $property = null, ?Model $source = null, ?CarbonInterface $at = null, ?string $bankRef = null): LedgerTransaction
    {
        return $this->ledger->post($kind, $owner, $this->lines([
            ['debit', $debit, $amount],
            ['credit', $credit, $amount],
        ]), $key, $property, $source, $at, $bankRef);
    }

    /** Bỏ các dòng 0 đồng, ví dụ hóa đơn không có điện nước. */
    private function lines(array $rows): array
    {
        $lines = [];

        foreach ($rows as [$side, $account, $amount]) {
            if ($amount < 0) {
                throw new LedgerException('Số tiền không được âm.');
            }

            if ($amount > 0) {
                $lines[] = Line::{$side}($account, $amount);
            }
        }

        return $lines ?: throw new LedgerException('Số tiền phải lớn hơn 0.');
    }
}
