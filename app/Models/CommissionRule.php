<?php

namespace App\Models;

use App\Enums\CommissionKind;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Đổi tỷ lệ là thêm dòng mới, không sửa dòng cũ, để luôn xem lại được lịch sử. */
class CommissionRule extends Model
{
    use Auditable;

    public const UPDATED_AT = null;

    protected $fillable = ['owner_id', 'property_id', 'kind', 'percent', 'effective_from', 'created_by'];

    protected function casts(): array
    {
        return [
            'kind' => CommissionKind::class,
            'percent' => 'decimal:2',
            'effective_from' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Không sửa tỷ lệ cũ, hãy thêm tỷ lệ mới.'));
        static::deleting(fn () => throw new LogicException('Không xóa lịch sử tỷ lệ.'));
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditLabel(): string
    {
        $this->loadMissing(['owner', 'property']);

        return $this->kind->getLabel().': '.($this->property ?? $this->owner)->name;
    }
}
