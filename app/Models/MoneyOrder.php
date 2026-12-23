<?php

namespace App\Models;

use App\Enums\MoneyOrderKind;
use App\Enums\MoneyOrderStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Đề nghị do kế toán lập, giám đốc duyệt. Thay đổi qua App\Settlement\MoneyOrderService. */
class MoneyOrder extends Model
{
    use Auditable;

    protected $guarded = [];

    protected $attributes = ['status' => 'cho_duyet', 'attempt' => 1];

    protected function casts(): array
    {
        return [
            'kind' => MoneyOrderKind::class, 'status' => MoneyOrderStatus::class, 'amount' => 'integer', 'attempt' => 'integer',
            'decided_at' => 'datetime', 'paid_at' => 'datetime',
        ];
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', MoneyOrderStatus::open());
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(OwnerStatement::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Khóa ghi sổ của lần thực hiện hiện tại. */
    public function ledgerKey(): string
    {
        return "order:{$this->id}:{$this->attempt}";
    }

    public function auditLabel(): string
    {
        return $this->kind->getLabel().', '.number_format($this->amount, 0, ',', '.').' đ';
    }
}
