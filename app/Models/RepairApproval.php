<?php

namespace App\Models;

use App\Enums\RepairDecision;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Bằng chứng chủ nhà đã quyết định gì, số tiền nào, lúc nào. Chỉ thêm. */
class RepairApproval extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['decision' => RepairDecision::class, 'amount' => 'integer', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Không sửa quyết định của chủ nhà.'));
        static::deleting(fn () => throw new LogicException('Không xóa quyết định của chủ nhà.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(RepairOption::class, 'option_id');
    }
}
