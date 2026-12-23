<?php

namespace App\Ledger;

use InvalidArgumentException;

/** Tính phần trăm bằng số nguyên, không dùng số thực, để không lệch đồng nào. */
final class Percent
{
    /** @param string $percent dạng "12.50", đúng như RateResolver trả về */
    public static function of(int $amount, string $percent): int
    {
        if ($amount < 0 || ! preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $percent, $m)) {
            throw new InvalidArgumentException("Tỷ lệ hoặc số tiền không hợp lệ: {$percent}");
        }

        $hundredths = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');

        if ($hundredths > 10000) {
            throw new InvalidArgumentException('Tỷ lệ không được quá 100%.');
        }

        // Nửa đồng làm tròn lên.
        return intdiv($amount * $hundredths + 5000, 10000);
    }
}
