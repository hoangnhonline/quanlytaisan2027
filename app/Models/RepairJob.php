<?php

namespace App\Models;

use App\Enums\RepairStatus;
use App\Ledger\Percent;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Thay đổi qua App\Repairs\RepairService. */
class RepairJob extends Model
{
    use Auditable;

    protected $guarded = [];

    protected $attributes = ['status' => 'nhap', 'version' => 1, 'is_emergency' => false, 'approved_amount' => 0, 'actual_cost' => 0, 'fee' => 0, 'current_rent' => 0];

    protected function casts(): array
    {
        return [
            'status' => RepairStatus::class, 'is_emergency' => 'boolean', 'repair_percent' => 'decimal:2',
            'version' => 'integer', 'current_rent' => 'integer', 'approved_amount' => 'integer', 'extra_amount' => 'integer', 'actual_cost' => 'integer', 'fee' => 'integer',
            'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    /** Tiền làm cộng phí quản lý: số chủ nhà phải ứng. */
    public function withFee(int $works): int
    {
        return $works + Percent::of($works, $this->repair_percent);
    }

    public function isEditable(): bool
    {
        return ! $this->is_emergency && in_array($this->status, [RepairStatus::Nhap, RepairStatus::YeuCauChinh], true);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(RepairOption::class);
    }

    /** Các phương án của bản hiện tại. */
    public function currentOptions(): HasMany
    {
        return $this->options()->where('version', $this->version)->orderBy('position');
    }

    public function approvedOption(): BelongsTo
    {
        return $this->belongsTo(RepairOption::class, 'approved_option_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(RepairApproval::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(RepairExpense::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
