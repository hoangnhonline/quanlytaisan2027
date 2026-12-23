<?php

namespace App\Models;

use App\Enums\MoneyOrderStatus;
use App\Enums\StatementStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Sao kê một tháng của một chủ nhà. Lập và thay đổi qua App\Settlement. */
class OwnerStatement extends Model
{
    use Auditable;

    protected $guarded = [];

    protected $attributes = ['status' => 'nhap', 'opening_balance' => 0, 'closing_balance' => 0];

    protected function casts(): array
    {
        return [
            'period' => 'immutable_date:Y-m-d', 'closed_at' => 'datetime', 'status' => StatementStatus::class,
            'opening_balance' => 'integer', 'closing_balance' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(LedgerEntry::class, 'owner_statement_entries', 'statement_id', 'ledger_entry_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(MoneyOrder::class, 'statement_id');
    }

    /** Lệnh chuyển tiền của kỳ này, bỏ qua các lần bị từ chối hoặc hủy. */
    public function payout(): HasOne
    {
        return $this->hasOne(MoneyOrder::class, 'statement_id')->ofMany(['id' => 'max'], fn ($query) => $query
            ->whereNotIn('status', [MoneyOrderStatus::TuChoi, MoneyOrderStatus::Huy]));
    }

    public function month(): string
    {
        return $this->period->format('m/Y');
    }

    public function auditLabel(): string
    {
        return 'Sao kê '.$this->month().', '.$this->loadMissing('owner')->owner->name;
    }
}
