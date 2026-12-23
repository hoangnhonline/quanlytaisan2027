<?php

namespace App\Services;

use App\Enums\CommissionKind;
use App\Exceptions\MissingRateException;
use App\Models\CommissionRule;
use App\Models\Property;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Tỷ lệ của tài sản được ưu tiên; tài sản không cài riêng thì lấy tỷ lệ của chủ nhà. */
class RateResolver
{
    /**
     * Trả về chuỗi như "10.00" để tính tiền không sai số, hoặc null nếu chưa cài.
     * Danh sách nhiều tài sản cần nạp trước: with(['commissionRules', 'owner.commissionRules']).
     */
    public function find(Property $property, CommissionKind $kind, ?CarbonInterface $date = null): ?string
    {
        $property->loadMissing(['commissionRules', 'owner.commissionRules']);
        $date = ($date ?? today())->toDateString();

        return $this->current($property->commissionRules, $kind, $date)?->percent
            ?? $this->current($property->owner->commissionRules, $kind, $date)?->percent;
    }

    /** Dùng khi lập hợp đồng hoặc gửi phương án: thiếu tỷ lệ thì phải dừng, không tự đoán. */
    public function get(Property $property, CommissionKind $kind, ?CarbonInterface $date = null): string
    {
        return $this->find($property, $kind, $date) ?? throw MissingRateException::for($property, $kind);
    }

    /** @param Collection<int, CommissionRule> $rules */
    private function current(Collection $rules, CommissionKind $kind, string $date): ?CommissionRule
    {
        return $rules
            ->filter(fn (CommissionRule $rule) => $rule->kind === $kind && $rule->effective_from->toDateString() <= $date)
            ->sortBy([['effective_from', 'desc'], ['id', 'desc']])
            ->first();
    }
}
