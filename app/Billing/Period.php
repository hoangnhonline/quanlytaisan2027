<?php

namespace App\Billing;

use App\Models\Lease;
use Carbon\CarbonImmutable;

/**
 * Một kỳ thu tiền. Kỳ dài một tháng, tính từ ngày bắt đầu hợp đồng:
 * hợp đồng từ 15/9 có các kỳ 15/9–14/10, 15/10–14/11...
 */
final readonly class Period
{
    private function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public int $days,
        public int $fullDays,
    ) {}

    public static function nth(Lease $lease, int $index): ?self
    {
        $start = $lease->start_date->addMonthsNoOverflow($index);
        $fullEnd = $lease->start_date->addMonthsNoOverflow($index + 1)->subDay();
        $end = $fullEnd->min($lease->lastDay());

        if ($start->gt($lease->lastDay())) {
            return null;
        }

        return new self($start, $end, (int) $start->diffInDays($end) + 1, (int) $start->diffInDays($fullEnd) + 1);
    }

    /** Kỳ cuối ngắn hơn một tháng thì tính theo số ngày, nửa đồng làm tròn lên. */
    public function rent(int $monthly): int
    {
        return $this->days === $this->fullDays
            ? $monthly
            : intdiv(2 * $monthly * $this->days + $this->fullDays, 2 * $this->fullDays);
    }

    /** Ngày thu đầu tiên không sớm hơn ngày bắt đầu kỳ. Tháng thiếu ngày thì lấy ngày cuối tháng. */
    public function dueDate(int $day): CarbonImmutable
    {
        $inMonth = fn (CarbonImmutable $month): CarbonImmutable => $month->setDay(min($day, $month->daysInMonth));
        $due = $inMonth($this->start);

        return $due->lt($this->start) ? $inMonth($this->start->startOfMonth()->addMonth()) : $due;
    }
}
