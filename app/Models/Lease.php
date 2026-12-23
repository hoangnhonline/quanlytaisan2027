<?php

namespace App\Models;

use App\Enums\LeaseStatus;
use App\Enums\MeterKind;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Lập và thay đổi qua App\Billing\LeaseService. Điều khoản tiền không sửa sau khi lập. */
class Lease extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date:Y-m-d',
            'end_date' => 'immutable_date:Y-m-d',
            'ended_on' => 'immutable_date:Y-m-d',
            'billing_from' => 'immutable_date:Y-m-d',
            'rent' => 'integer',
            'deposit' => 'integer',
            'rental_percent' => 'decimal:2',
            'status' => LeaseStatus::class,
        ];
    }

    /** Ngày ở cuối cùng, tính cả kết thúc sớm. */
    public function lastDay(): CarbonImmutable
    {
        return $this->ended_on ?? $this->end_date;
    }

    public function daysLeft(): int
    {
        return (int) CarbonImmutable::today()->diffInDays($this->lastDay());
    }

    /** Tiền thuê một tháng của kỳ bắt đầu vào ngày này. */
    public function rentOn(CarbonInterface $date): int
    {
        return $this->rentSteps
            ->filter(fn (LeaseRentStep $step) => $step->from_date->lte($date))
            ->sortByDesc('from_date')->first()?->rent ?? $this->rent;
    }

    /** @return list<MeterKind> các đồng hồ có tính tiền */
    public function meters(): array
    {
        return array_values(array_filter(MeterKind::cases(), fn (MeterKind $kind) => $this->meterPrice($kind) > 0));
    }

    public function meterPrice(MeterKind $kind): int
    {
        return (int) ($kind === MeterKind::Dien ? $this->electricity_price : $this->water_price);
    }

    public function meterStart(MeterKind $kind): int
    {
        return (int) ($kind === MeterKind::Dien ? $this->electricity_start : $this->water_start);
    }

    /** Hợp đồng chưa hủy có ngày ở giao với khoảng này. */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('status', '!=', LeaseStatus::Huy)
            ->whereDate('start_date', '<=', $to)
            ->whereRaw('COALESCE(ended_on, end_date) >= ?', [$from->toDateString()]);
    }

    public function scopeOccupiedOn(Builder $query, CarbonInterface $date): void
    {
        $query->overlapping($date, $date);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function rentSteps(): HasMany
    {
        return $this->hasMany(LeaseRentStep::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function code(): string
    {
        return 'HDT'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function auditLabel(): string
    {
        return $this->code().', '.$this->loadMissing('tenant')->tenant->name;
    }
}
