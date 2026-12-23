<?php

namespace App\Ledger;

use App\Enums\LedgerAccount;
use InvalidArgumentException;

/** Một dòng bút toán. Số tiền là số nguyên đồng, luôn lớn hơn 0. */
final readonly class Line
{
    private function __construct(
        public LedgerAccount $account,
        public int $debit,
        public int $credit,
    ) {
        if ($debit < 0 || $credit < 0 || ($debit === 0) === ($credit === 0)) {
            throw new InvalidArgumentException('Số tiền phải lớn hơn 0.');
        }
    }

    public static function debit(LedgerAccount $account, int $amount): self
    {
        return new self($account, $amount, 0);
    }

    public static function credit(LedgerAccount $account, int $amount): self
    {
        return new self($account, 0, $amount);
    }

    public function reversed(): self
    {
        return new self($this->account, $this->credit, $this->debit);
    }
}
