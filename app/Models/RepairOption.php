<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bản đã gửi chủ nhà thì không sửa; chỉnh là tạo bản mới. */
class RepairOption extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['version' => 'integer', 'position' => 'integer', 'days' => 'integer', 'expected_rent' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(RepairItem::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(RepairJob::class, 'repair_job_id');
    }

    /** Tiền làm, chưa gồm phí. */
    public function cost(): int
    {
        return (int) $this->items->sum('amount');
    }

    public function label(): string
    {
        return 'Phương án '.chr(64 + $this->position).': '.$this->name;
    }
}
